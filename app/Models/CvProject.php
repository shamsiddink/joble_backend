<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CvProject extends Model
{
    protected $table = 'cv_projects';

    public $timestamps = false;

    protected $fillable = ['position', 'name', 'role', 'url', 'description'];

    public function cv(): BelongsTo
    {
        return $this->belongsTo(Cv::class);
    }
}
