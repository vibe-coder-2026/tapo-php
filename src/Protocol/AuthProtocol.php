<?php

declare(strict_types=1);

namespace Tapo\Protocol;

/**
 * NEW protocol for modern Tapo devices.
 * Uses seed-based handshake, AES-128-CBC with rotating IV, and SHA256 signatures.
 *
 * Based on Python implementation:
 * https://github.com/almottier/TapoP100/commit/04c452fd8af9d8505e4177ba3df157372ce3ee0c
 */
class AuthProtocol
{
    private string $address;
    private string $username;
    private string $password;

    private ?string $key = null;
    private ?string $iv = null;
    private ?int $seq = null;
    private ?string $sig = null;

    private string $cookieFile;
    private \CurlHandle $curl;

    public function __construct(string $address, string $username, string $password)
    {
        $this->address = $address;
        $this->username = $username;
        $this->password = $password;

        $this->cookieFile = tempnam(sys_get_temp_dir(), 'tapo_cookie_');
        $this->curl = curl_init();
        curl_setopt_array($this->curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_COOKIEJAR => $this->cookieFile,
            CURLOPT_COOKIEFILE => $this->cookieFile,
            CURLOPT_TIMEOUT => 3,
            CURLOPT_CONNECTTIMEOUT => 1,
        ]);
    }

    public function __destruct()
    {
        curl_close($this->curl);
        if (file_exists($this->cookieFile)) {
            unlink($this->cookieFile);
        }
    }

    private function calcAuthHash(string $username, string $password): string
    {
        // SHA256( SHA1(username) + SHA1(password) )
        return hash('sha256', hash('sha1', $username, true) . hash('sha1', $password, true), true);
    }

    private function requestRaw(string $path, string $data, array $params = []): string
    {
        $url = "http://{$this->address}/app/{$path}";
        if ($params) {
            $url .= '?' . http_build_query($params);
        }

        curl_setopt_array($this->curl, [
            CURLOPT_URL => $url,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $data,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/octet-stream',
                'Content-Length: ' . strlen($data),
            ],
        ]);

        $response = curl_exec($this->curl);
        $httpCode = curl_getinfo($this->curl, CURLINFO_HTTP_CODE);

        if ($response === false) {
            throw new \RuntimeException('HTTP request failed: ' . curl_error($this->curl));
        }
        if ($httpCode >= 400) {
            throw new \RuntimeException("HTTP error {$httpCode}");
        }

        return $response;
    }

    /**
     * Pack sequence number as 4-byte big-endian signed integer.
     */
    private function packSeq(int $seq): string
    {
        // pack('N', ...) is unsigned 32-bit big-endian; masking handles negative values
        return pack('N', $seq & 0xFFFFFFFF);
    }

    /**
     * Unpack 4 bytes as big-endian signed 32-bit integer.
     */
    private static function unpackSignedInt32(string $bytes): int
    {
        $unsigned = unpack('N', $bytes)[1];
        if ($unsigned >= 0x80000000) {
            return $unsigned - 0x100000000;
        }
        return $unsigned;
    }

    private function encrypt(string $data): string
    {
        $this->seq++;
        $seqBytes = $this->packSeq($this->seq);

        // PKCS#7 padding
        $padLen = 16 - (strlen($data) % 16);
        $data .= str_repeat(chr($padLen), $padLen);

        // AES-128-CBC encrypt: IV = 12-byte base IV + 4-byte seq
        $fullIv = $this->iv . $seqBytes;
        $ciphertext = openssl_encrypt($data, 'aes-128-cbc', $this->key, OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING, $fullIv);

        if ($ciphertext === false) {
            throw new \RuntimeException('AES encryption failed: ' . openssl_error_string());
        }

        // Signature: SHA256(sig_key + seq + ciphertext)
        $signature = hash('sha256', $this->sig . $seqBytes . $ciphertext, true);

        return $signature . $ciphertext;
    }

    private function decrypt(string $data): string
    {
        $seqBytes = $this->packSeq($this->seq);

        // Skip first 32 bytes (signature), decrypt the rest
        $ciphertext = substr($data, 32);

        $fullIv = $this->iv . $seqBytes;
        $decrypted = openssl_decrypt($ciphertext, 'aes-128-cbc', $this->key, OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING, $fullIv);

        if ($decrypted === false) {
            throw new \RuntimeException('AES decryption failed: ' . openssl_error_string());
        }

        // Remove PKCS#7 padding
        $padLen = ord($decrypted[strlen($decrypted) - 1]);
        $decrypted = substr($decrypted, 0, -$padLen);

        return $decrypted;
    }

    public function initialize(): void
    {
        $localSeed = random_bytes(16);

        // Handshake 1: send local seed, receive remote seed + server hash
        $response = $this->requestRaw('handshake1', $localSeed);
        $remoteSeed = substr($response, 0, 16);
        $serverHash = substr($response, 16);

        // Try credential combinations
        $authHash = null;
        $credentialSets = [
            [$this->username, $this->password],
            ['', ''],
            ['kasa@tp-link.net', 'kasaSetup'],
        ];

        foreach ($credentialSets as [$user, $pass]) {
            $ah = $this->calcAuthHash($user, $pass);
            $localSeedAuthHash = hash('sha256', $localSeed . $remoteSeed . $ah, true);
            if ($localSeedAuthHash === $serverHash) {
                $authHash = $ah;
                break;
            }
        }

        if ($authHash === null) {
            throw new \RuntimeException('Failed to authenticate');
        }

        // Handshake 2: send SHA256(remote_seed + local_seed + auth_hash)
        $this->requestRaw('handshake2', hash('sha256', $remoteSeed . $localSeed . $authHash, true));

        // Derive session keys
        $this->key = substr(hash('sha256', "lsk" . $localSeed . $remoteSeed . $authHash, true), 0, 16);

        $ivSeq = hash('sha256', "iv" . $localSeed . $remoteSeed . $authHash, true);
        $this->iv = substr($ivSeq, 0, 12);
        $this->seq = self::unpackSignedInt32(substr($ivSeq, -4));

        $this->sig = substr(hash('sha256', "ldk" . $localSeed . $remoteSeed . $authHash, true), 0, 28);
    }

    public function request(string $method, ?array $params = null): mixed
    {
        if ($this->key === null) {
            $this->initialize();
        }

        $payload = ['method' => $method];
        if ($params !== null) {
            $payload['params'] = $params;
        }

        // Encrypt and send
        $encrypted = $this->encrypt(json_encode($payload));
        $result = $this->requestRaw('request', $encrypted, ['seq' => $this->seq]);

        // Decrypt response
        $data = json_decode($this->decrypt($result), true);

        if ($data['error_code'] !== 0) {
            $this->key = null;
            throw new \RuntimeException("Error code: {$data['error_code']}");
        }

        return $data['result'] ?? null;
    }
}
