<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Шестизначный код входа на почту (App\Services\Auth\EmailCodeLogin) */
class LoginCode extends Model
{
    protected $fillable = ['email', 'code_hash', 'expires_at', 'ip'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'consumed_at' => 'datetime'];
    }
}
