<?php

namespace App\Enums;

enum WorkType: string
{
    use ValuesTrait;

    case FullTime = 'full_time';
    case PartTime = 'part_time';
    case Practice = 'practice';
    case Freelance = 'freelance';
}
