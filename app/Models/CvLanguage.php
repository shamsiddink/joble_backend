<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CvLanguage extends Model
{
    protected $table = 'cv_languages';

    public $timestamps = false;

    protected $fillable = ['position', 'name', 'level'];

    public function cv(): BelongsTo
    {
        return $this->belongsTo(Cv::class);
    }
}
