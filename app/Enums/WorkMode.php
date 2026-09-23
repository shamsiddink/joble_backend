<?php

namespace App\Enums;

enum WorkMode: string
{
    use ValuesTrait;

    case Office = 'office';
    case Hybrid = 'hybrid';
    case Remote = 'remote';
}
