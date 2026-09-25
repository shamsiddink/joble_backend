<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ResumeExperience extends Model
{
    public $timestamps = false;

    protected $fillable = ['company', 'position', 'city', 'website', 'started_on', 'finished_on', 'description', 'sort'];

    protected function casts(): array
    {
        return ['started_on' => 'date', 'finished_on' => 'date'];
    }

    public function isCurrent(): bool
    {
        return $this->finished_on === null;
    }
}
