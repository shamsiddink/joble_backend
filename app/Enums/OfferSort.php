<?php

namespace App\Enums;

enum OfferSort: string
{
    use ValuesTrait;

    case Default = 'default';
    case Latest = 'latest';
    case SalaryDesc = 'salary_desc';
    case SalaryAsc = 'salary_asc';
}
