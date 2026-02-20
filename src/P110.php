<?php

declare(strict_types=1);

namespace Tapo;

class P110 extends P100
{
    public function getEnergyUsage(): array
    {
        return $this->request('get_energy_usage');
    }

    public function getEnergyData(int $startTimestamp, int $endTimestamp, MeasureInterval $interval): array
    {
        return $this->request('get_energy_data', [
            'start_timestamp' => $startTimestamp,
            'end_timestamp' => $endTimestamp,
            'interval' => $interval->value,
        ]);
    }
}
