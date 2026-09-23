<?php

namespace App\Enums;

enum AlertFrequency: string
{
    use ValuesTrait;

    case Instant = 'instant';
    case Daily = 'daily';
    case Weekly = 'weekly';
}
