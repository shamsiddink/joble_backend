<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Таблица files: логотипы и резюме. */
class StoredFile extends Model
{
    const UPDATED_AT = null;

    protected $table = 'files';

    protected $fillable = ['owner_user_id', 'disk', 'path', 'original_name', 'mime', 'size_bytes', 'sha256'];

    protected function casts(): array
    {
        return ['size_bytes' => 'integer'];
    }
}
