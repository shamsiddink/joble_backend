<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CvSkill extends Model
{
    protected $table = 'cv_skills';

    public $timestamps = false;

    protected $fillable = ['position', 'name'];

    public function cv(): BelongsTo
    {
        return $this->belongsTo(Cv::class);
    }
}
