<?php

declare(strict_types=1);

namespace Tapo;

class P100 extends Device
{
    public function getStatus(): bool
    {
        return $this->getDeviceInfo()['device_on'];
    }

    public function setStatus(bool $status): mixed
    {
        return $this->request('set_device_info', ['device_on' => $status]);
    }

    public function turnOn(): mixed
    {
        return $this->setStatus(true);
    }

    public function turnOff(): mixed
    {
        return $this->setStatus(false);
    }

    public function toggleState(): mixed
    {
        return $this->setStatus(!$this->getStatus());
    }

    public function turnOnWithDelay(int $delay): mixed
    {
        return $this->switchWithDelay(true, $delay);
    }

    public function turnOffWithDelay(int $delay): mixed
    {
        return $this->switchWithDelay(false, $delay);
    }
}
