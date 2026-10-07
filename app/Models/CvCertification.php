<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CvCertification extends Model
{
    protected $table = 'cv_certifications';

    public $timestamps = false;

    protected $fillable = ['position', 'name', 'issuer', 'issued_month', 'url'];

    public function cv(): BelongsTo
    {
        return $this->belongsTo(Cv::class);
    }
}
