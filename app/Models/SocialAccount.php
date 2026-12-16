<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Привязанный вход через соцсеть: Google, GitHub, Apple ID или Telegram */
class SocialAccount extends Model
{
    public const PROVIDERS = ['google', 'github', 'apple', 'telegram'];

    protected $fillable = ['user_id', 'provider', 'provider_user_id', 'email', 'name'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
