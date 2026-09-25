<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Рабочее пространство работодателя: свои компании, вакансии и счета. */
class Tenant extends Model
{
    use SoftDeletes;

    protected $fillable = ['slug', 'name', 'settings'];

    protected function casts(): array
    {
        return ['settings' => 'array'];
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'tenant_members')->withPivot('role', 'created_at');
    }

    public function companies(): HasMany
    {
        return $this->hasMany(Company::class);
    }

    public function offers(): HasMany
    {
        return $this->hasMany(Offer::class);
    }

    public function logo(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'logo_file_id');
    }
}
