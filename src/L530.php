<?php

declare(strict_types=1);

namespace Tapo;

class L530 extends P110
{
    public function setBrightness(int $brightness): mixed
    {
        return $this->request('set_device_info', ['brightness' => $brightness]);
    }

    public function setColorTemp(int $colorTemp): mixed
    {
        return $this->request('set_device_info', ['color_temp' => $colorTemp]);
    }

    public function setColor(int $hue, int $saturation): mixed
    {
        return $this->request('set_device_info', [
            'color_temp' => 0,
            'hue' => $hue,
            'saturation' => $saturation,
        ]);
    }
}
