<?php

namespace App\Enums;

enum CompanyStatus: string
{
    use ValuesTrait;

    case Pending = 'pending';
    case Active = 'active';
    case Blocked = 'blocked';
}
