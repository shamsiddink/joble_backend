<?php

namespace App\Enums;

/** public — виден всем, employers — только работодателям, link — по прямой ссылке. */
enum ResumeVisibility: string
{
    use ValuesTrait;

    case Public = 'public';
    case Employers = 'employers';
    case Link = 'link';
}
