<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Подписка браузера на уведомления (Web Push). */
class PushSubscription extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['last_used_at' => 'datetime'];
    }
}
