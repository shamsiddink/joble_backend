<?php

namespace App\Enums;

enum ExperienceLevel: string
{
    use ValuesTrait;

    case Intern = 'intern';
    case Junior = 'junior';
    case Mid = 'mid';
    case Senior = 'senior';
    case Lead = 'lead';
    case Manager = 'manager';
}
