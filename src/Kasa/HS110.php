<?php

declare(strict_types=1);

namespace Tapo\Kasa;

class HS110 extends HS100
{
    public function getEnergyUsage(): array
    {
        $result = $this->request(['emeter' => ['get_realtime' => []]]);
        return $result['emeter']['get_realtime'];
    }

    public function getEnergyDaily(int $month, int $year): array
    {
        $result = $this->request(['emeter' => ['get_daystat' => ['month' => $month, 'year' => $year]]]);
        return $result['emeter']['get_daystat'];
    }

    public function getEnergyMonthly(int $year): array
    {
        $result = $this->request(['emeter' => ['get_monthstat' => ['year' => $year]]]);
        return $result['emeter']['get_monthstat'];
    }
}
