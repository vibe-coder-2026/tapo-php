<?php

declare(strict_types=1);

namespace Tapo;

enum MeasureInterval: int
{
    case HOURS = 60;
    case DAYS = 1440;
    case MONTHS = 43200;
}
