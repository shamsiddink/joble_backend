<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CvEducation extends Model
{
    protected $table = 'cv_educations';

    public $timestamps = false;

    protected $fillable = ['position', 'institution', 'degree', 'field', 'start_month', 'end_month'];

    public function cv(): BelongsTo
    {
        return $this->belongsTo(Cv::class);
    }
}
