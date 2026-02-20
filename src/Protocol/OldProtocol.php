<?php

declare(strict_types=1);

namespace Tapo\Protocol;

/**
 * OLD protocol for legacy Tapo devices.
 * Uses RSA-1024 key exchange, AES-128-CBC with static IV, and token-based auth.
 *
 * Based on Python implementation:
 * https://github.com/almottier/TapoP100/commit/04c452fd8af9d8505e4177ba3df157372ce3ee0c
 */
class OldProtocol
{
    private string $address;
    private string $username;
    private string $password;

    private ?string $key = null;
    private ?string $iv = null;
    private ?string $token = null;
    private string $terminalUuid;

    /** @var \OpenSSLAsymmetricKey */
    private \OpenSSLAsymmetricKey $keypair;
    private string $keypairFile;

    private string $cookieFile;
    private \CurlHandle $curl;

    public function __construct(
        string $address,
        string $username,
        string $password,
        ?string $keypairFile = null
    ) {
        $this->address = $address;
        $this->username = $username;
        $this->password = $password;
        $this->terminalUuid = self::uuidv4();
        $this->keypairFile = $keypairFile ?? sys_get_temp_dir() . '/tapo.key';

        $this->createKeypair();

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

    private static function uuidv4(): string
    {
        $data = random_bytes(16);
        $data[6] = chr(ord($data[6]) & 0x0f | 0x40);
        $data[8] = chr(ord($data[8]) & 0x3f | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }

    private function createKeypair(): void
    {
        if (file_exists($this->keypairFile)) {
            $pem = file_get_contents($this->keypairFile);
            $key = openssl_pkey_get_private($pem);
            if ($key === false) {
                throw new \RuntimeException('Failed to load RSA keypair from file');
            }
            $this->keypair = $key;
        } else {
            $key = openssl_pkey_new([
                'private_key_bits' => 1024,
                'private_key_type' => OPENSSL_KEYTYPE_RSA,
            ]);
            if ($key === false) {
                throw new \RuntimeException('Failed to generate RSA keypair');
            }
            $this->keypair = $key;

            openssl_pkey_export($this->keypair, $privateKeyPem);
            file_put_contents($this->keypairFile, $privateKeyPem);
        }
    }

    private function getPublicKeyPem(): string
    {
        $details = openssl_pkey_get_details($this->keypair);
        // PHP's openssl already exports in PKCS#8 "PUBLIC KEY" format
        return $details['key'];
    }

    private function requestRaw(string $method, ?array $params = null): ?array
    {
        $url = "http://{$this->address}/app";
        if ($this->token) {
            $url .= '?token=' . urlencode($this->token);
        }

        $payload = [
            'method' => $method,
            'requestTimeMils' => (int) round(microtime(true) * 1000),
            'terminalUUID' => $this->terminalUuid,
        ];
        if ($params !== null) {
            $payload['params'] = $params;
        }

        $json = json_encode($payload);

        curl_setopt_array($this->curl, [
            CURLOPT_URL => $url,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $json,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Content-Length: ' . strlen($json),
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

        $data = json_decode($response, true);

        if ($data['error_code'] !== 0) {
            $this->key = null;
            throw new \RuntimeException("Error code: {$data['error_code']}");
        }

        return $data['result'] ?? null;
    }

    private function encrypt(string $data): string
    {
        // PKCS#7 padding
        $padLen = 16 - (strlen($data) % 16);
        $data .= str_repeat(chr($padLen), $padLen);

        // AES-128-CBC encrypt
        $ciphertext = openssl_encrypt($data, 'aes-128-cbc', $this->key, OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING, $this->iv);

        if ($ciphertext === false) {
            throw new \RuntimeException('AES encryption failed: ' . openssl_error_string());
        }

        return base64_encode($ciphertext);
    }

    private function decrypt(string $data): string
    {
        $ciphertext = base64_decode($data, true);
        if ($ciphertext === false) {
            throw new \RuntimeException('Base64 decode failed');
        }

        $decrypted = openssl_decrypt($ciphertext, 'aes-128-cbc', $this->key, OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING, $this->iv);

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
        $this->key = null;
        $this->token = null;

        // Send public key, receive encrypted symmetric keys
        $publicKey = $this->getPublicKeyPem();
        $result = $this->requestRaw('handshake', ['key' => $publicKey]);
        $encrypted = base64_decode($result['key'], true);

        // RSA PKCS#1 v1.5 decrypt to get AES key + IV
        $success = openssl_private_decrypt($encrypted, $decrypted, $this->keypair, OPENSSL_PKCS1_PADDING);
        if (!$success) {
            throw new \RuntimeException('RSA decryption failed: ' . openssl_error_string());
        }

        $this->key = substr($decrypted, 0, 16);
        $this->iv = substr($decrypted, 16, 16);

        // Login: SHA1 hex of username -> base64, raw password -> base64
        $usernameHash = hash('sha1', $this->username);
        $usernameB64 = base64_encode($usernameHash);
        $passwordB64 = base64_encode($this->password);

        $result = $this->request('login_device', [
            'username' => $usernameB64,
            'password' => $passwordB64,
        ]);
        $this->token = $result['token'];
    }

    public function request(string $method, ?array $params = null): mixed
    {
        if ($this->key === null) {
            $this->initialize();
        }

        $payload = [
            'method' => $method,
            'requestTimeMils' => (int) round(microtime(true) * 1000),
            'terminalUUID' => $this->terminalUuid,
        ];
        if ($params !== null) {
            $payload['params'] = $params;
        }

        // Encrypt payload
        $encrypted = $this->encrypt(json_encode($payload));

        // Send via securePassthrough
        $result = $this->requestRaw('securePassthrough', ['request' => $encrypted]);

        // Decrypt response
        $data = json_decode($this->decrypt($result['response']), true);

        if ($data['error_code'] !== 0) {
            $this->key = null;
            throw new \RuntimeException("Error code: {$data['error_code']}");
        }

        return $data['result'] ?? null;
    }
}
