<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Заявка банка на подключение к площадке (форма на сайте вместо самостоятельной регистрации банка).
 * Администратор связывается с банком, проверяет его и приглашает владельца (раздел «Приглашения» в /admin).
 */
class BankRequest extends Model
{
    public const STATUS_LABELS = [
        'new' => 'Новая',
        'in_progress' => 'В работе',
        'connected' => 'Банк подключён',
        'rejected' => 'Отклонена',
    ];

    protected $fillable = ['bank_slug', 'organization', 'contact_name', 'position', 'email', 'phone', 'note', 'status', 'admin_note'];

    public function getContactAttribute(): string
    {
        return trim($this->contact_name.($this->position ? ', '.$this->position : ''));
    }
}
