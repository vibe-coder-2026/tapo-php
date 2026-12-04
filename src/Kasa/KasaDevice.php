<?php

declare(strict_types=1);

namespace Tapo\Kasa;

class KasaDevice
{
    protected string $address;
    protected int $port;
    protected int $timeout;

    public function __construct(string $address, int $port = 9999, int $timeout = 3)
    {
        $this->address = $address;
        $this->port = $port;
        $this->timeout = $timeout;
    }

    private function encrypt(string $data): string
    {
        $key = 171;
        $encrypted = '';
        for ($i = 0, $len = strlen($data); $i < $len; $i++) {
            $key = ord($data[$i]) ^ $key;
            $encrypted .= chr($key);
        }
        return pack('N', strlen($encrypted)) . $encrypted;
    }

    private function decrypt(string $data): string
    {
        $key = 171;
        $decrypted = '';
        for ($i = 4, $len = strlen($data); $i < $len; $i++) {
            $byte = ord($data[$i]);
            $decrypted .= chr($byte ^ $key);
            $key = $byte;
        }
        return $decrypted;
    }

    public function request(array $command): array
    {
        // @-suppressed: stream_socket_client() emits an E_WARNING on failure
        // before returning false; the RuntimeException below carries the same
        // $errstr/$errno, so callers get one clean exception instead of a
        // warning + exception per failed poll.
        $socket = @stream_socket_client(
            "tcp://{$this->address}:{$this->port}",
            $errno,
            $errstr,
            $this->timeout
        );

        if ($socket === false) {
            throw new \RuntimeException("Connection to {$this->address}:{$this->port} failed: $errstr ($errno)");
        }

        stream_set_timeout($socket, $this->timeout);
        fwrite($socket, $this->encrypt(json_encode($command)));

        $response = '';
        while (!feof($socket)) {
            $chunk = fread($socket, 4096);
            if ($chunk === false) {
                break;
            }
            $response .= $chunk;
        }
        fclose($socket);

        if ($response === '') {
            throw new \RuntimeException('Empty response from device');
        }

        $data = json_decode($this->decrypt($response), true);
        if ($data === null) {
            throw new \RuntimeException('Invalid JSON in device response');
        }

        return $data;
    }

    public function getDeviceInfo(): array
    {
        $result = $this->request(['system' => ['get_sysinfo' => null]]);
        return $result['system']['get_sysinfo'];
    }

    public function getDeviceName(): string
    {
        return $this->getDeviceInfo()['alias'];
    }
}
