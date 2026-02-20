<?php

declare(strict_types=1);

namespace Tapo;

use Tapo\Protocol\AuthProtocol;
use Tapo\Protocol\OldProtocol;

class Device
{
    protected string $address;
    protected string $email;
    protected string $password;
    protected ?string $preferredProtocol;
    protected array $kwargs;

    protected AuthProtocol|OldProtocol|null $protocol = null;

    public function __construct(
        string $address,
        string $email,
        string $password,
        ?string $preferredProtocol = null,
        array $kwargs = []
    ) {
        $this->address = $address;
        $this->email = $email;
        $this->password = $password;
        $this->preferredProtocol = $preferredProtocol;
        $this->kwargs = $kwargs;
    }

    protected function doInitialize(): void
    {
        $protocolMap = [
            'new' => AuthProtocol::class,
            'old' => OldProtocol::class,
        ];

        if ($this->preferredProtocol && isset($protocolMap[$this->preferredProtocol])) {
            $protocolsToTry = [$protocolMap[$this->preferredProtocol]];
        } else {
            $protocolsToTry = array_values($protocolMap);
        }

        $lastException = null;
        foreach ($protocolsToTry as $protocolClass) {
            try {
                $protocol = new $protocolClass($this->address, $this->email, $this->password, ...array_values($this->kwargs));
                $protocol->initialize();
                $this->protocol = $protocol;
                return;
            } catch (\Throwable $e) {
                $lastException = $e;
            }
        }

        throw new \RuntimeException(
            'Failed to initialize any protocol' . ($lastException ? ': ' . $lastException->getMessage() : '')
        );
    }

    public function request(string $method, ?array $params = null): mixed
    {
        if ($this->protocol === null) {
            $this->doInitialize();
        }
        return $this->protocol->request($method, $params);
    }

    public function handshake(): void
    {
        if ($this->protocol === null) {
            $this->doInitialize();
        }
    }

    public function login(): void
    {
        $this->handshake();
    }

    public function getDeviceInfo(): array
    {
        return $this->request('get_device_info');
    }

    public function getDeviceName(): string
    {
        $data = $this->getDeviceInfo();
        return base64_decode($data['nickname']);
    }

    public function switchWithDelay(bool $state, int $delay): mixed
    {
        return $this->request('add_countdown_rule', [
            'delay' => $delay,
            'desired_states' => ['on' => $state],
            'enable' => true,
            'remain' => $delay,
        ]);
    }
}
