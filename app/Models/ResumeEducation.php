<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ResumeEducation extends Model
{
    protected $table = 'resume_educations';

    public $timestamps = false;

    protected $fillable = ['kind', 'institution', 'faculty', 'degree', 'finished_year', 'sort'];
}
