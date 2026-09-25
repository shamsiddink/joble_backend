<?php

namespace App\Enums;

enum EducationDegree: string
{
    use ValuesTrait;

    case Secondary = 'secondary';
    case Vocational = 'vocational';
    case Bachelor = 'bachelor';
    case Master = 'master';
    case Phd = 'phd';
}
