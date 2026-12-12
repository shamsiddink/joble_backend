<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Банк: направление ленты, владелец компаний и вакансий. */
class Bank extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'keywords' => 'array',
            'socials' => 'array',
            'compact' => 'boolean',
            'placeholder' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /** @var array<int, string>|null */
    private static ?array $slugs = null;

    /**
     * slug банка по id — для поля bank_key в ответах. Справочник маленький: читаем его один раз
     * за запрос, а не по запросу на каждую карточку ленты.
     */
    public static function slugById(?int $id): ?string
    {
        if ($id === null) {
            return null;
        }
        self::$slugs ??= static::query()->pluck('slug', 'id')->all();

        return self::$slugs[$id] ?? null;
    }

    /** id банка по slug (bank_key с фронта) */
    public static function idBySlug(?string $slug): ?int
    {
        if ($slug === null || $slug === '') {
            return null;
        }
        self::$slugs ??= static::query()->pluck('slug', 'id')->all();
        $id = array_search($slug, self::$slugs, true);

        return $id === false ? null : (int) $id;
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function companies(): HasMany
    {
        return $this->hasMany(Company::class);
    }

    public function offers(): HasMany
    {
        return $this->hasMany(Offer::class);
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class, 'hq_city_id');
    }

    public function logoFile(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'logo_file_id');
    }

    /** Компания вакансии сопоставляется с банком по ключевым словам (как на фронте). */
    public static function matchByCompanyName(string $companyName): ?self
    {
        $whole = self::normalize($companyName);
        if ($whole === '') {
            return null;
        }

        $words = array_filter(array_map(
            fn (string $word) => self::normalize($word),
            preg_split('/[\s«»"\'().,-]+/u', $companyName) ?: [],
        ));

        foreach (self::query()->orderBy('sort')->get() as $bank) {
            foreach ($bank->keywords ?? [] as $keyword) {
                $key = self::normalize($keyword);
                // Короткие ключи (nbu, avo, tbc) сверяем целым словом, иначе «avo» найдётся внутри «Savodxon»
                $hit = mb_strlen($key) <= 4
                    ? in_array($key, $words, true) || in_array($key.'bank', $words, true)
                    : str_contains($whole, $key);

                if ($hit) {
                    return $bank;
                }
            }
        }

        return null;
    }

    private static function normalize(string $value): string
    {
        return preg_replace('/[^\p{L}\p{N}]/u', '', mb_strtolower(str_replace('ʻ', '', $value))) ?? '';
    }
}
