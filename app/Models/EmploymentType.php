<?php

namespace App\Models;

use App\Models\Concerns\HasLocalizedName;
use Illuminate\Database\Eloquent\Model;

class EmploymentType extends Model
{
    use HasLocalizedName;

    public $timestamps = false;

    protected $guarded = ['id'];
}
