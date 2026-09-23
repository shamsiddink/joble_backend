<?php

namespace App\Enums;

enum CompanyRole: string
{
    use ValuesTrait;

    case Owner = 'owner';
    case Admin = 'admin';
    case Recruiter = 'recruiter';
}
