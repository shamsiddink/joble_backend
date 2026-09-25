<?php

namespace App\Enums;

enum ResumeStatus: string
{
    use ValuesTrait;

    case Draft = 'draft';
    case Published = 'published';
    case Hidden = 'hidden';
}
