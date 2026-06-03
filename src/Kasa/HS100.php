<?php

declare(strict_types=1);

namespace Tapo\Kasa;

class HS100 extends KasaDevice
{
    public function getStatus(): bool
    {
        return (bool) $this->getDeviceInfo()['relay_state'];
    }

    public function setStatus(bool $status): void
    {
        $this->request(['system' => ['set_relay_state' => ['state' => (int) $status]]]);
    }

    public function turnOn(): void
    {
        $this->setStatus(true);
    }

    public function turnOff(): void
    {
        $this->setStatus(false);
    }

    public function toggleState(): void
    {
        $this->setStatus(!$this->getStatus());
    }
}
