<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CvExperience extends Model
{
    protected $table = 'cv_experiences';

    public $timestamps = false;

    protected $fillable = ['position', 'company', 'job_title', 'city', 'start_month', 'end_month', 'is_current', 'description'];

    protected $casts = ['is_current' => 'boolean'];

    public function cv(): BelongsTo
    {
        return $this->belongsTo(Cv::class);
    }
}
