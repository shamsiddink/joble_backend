<?php

namespace App\Enums;

enum ApplyMethod: string
{
    use ValuesTrait;

    case Internal = 'internal';
    case External = 'external';
    case Email = 'email';
}
