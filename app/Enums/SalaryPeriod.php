<?php

namespace App\Enums;

enum SalaryPeriod: string
{
    use ValuesTrait;

    case Hour = 'hour';
    case Day = 'day';
    case Month = 'month';
    case Year = 'year';
}
