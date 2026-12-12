<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

/**
 * Официальный почтовый домен банка (раздел «Домены банков» в /admin).
 * Код подтверждения, пришедший на адрес в таком домене, подтверждает банк без модератора.
 */
class VerifiedEmailDomain extends Model
{
    protected $fillable = ['bank_slug', 'domain'];

    /** «HR@Kapitalbank.UZ » → «kapitalbank.uz» */
    public static function normalize(string $value): string
    {
        return strtolower(trim((string) preg_replace('/^.*@/', '', trim($value))));
    }

    protected function domain(): Attribute
    {
        return Attribute::set(fn (?string $value) => $value === null ? null : self::normalize($value));
    }

    protected function bankSlug(): Attribute
    {
        return Attribute::set(fn (?string $value) => $value === null ? null : strtolower(trim($value)));
    }
}
