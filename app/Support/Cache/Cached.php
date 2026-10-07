<?php

namespace App\Support\Cache;

use Closure;
use Illuminate\Cache\TaggableStore;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;

/**
 * Тонкая обёртка над кэшем: помеченные группы ключей и их сброс.
 * Теги поддерживает Redis; на файловом или массивном драйвере всё работает без них.
 */
class Cached
{
    /** Группы ключей — сбрасываются целиком при изменении данных. */
    public const OFFERS = 'offers';

    public const FACETS = 'facets';

    public const MAP = 'map';

    public const DICTIONARIES = 'dictionaries';

    public const BANKS = 'banks';

    public const COMPANIES = 'companies';

    public static function remember(string $tag, string $key, int $ttl, Closure $callback): mixed
    {
        if ($ttl <= 0) {
            return $callback();
        }

        return self::store($tag)->remember($key, $ttl, $callback);
    }

    /** Сброс групп: вызывается из наблюдателей моделей и индексатора вакансий. */
    public static function flush(string ...$tags): void
    {
        if (! self::taggable()) {
            // Без тегов точечно не сбросить — чистим кэш целиком
            Cache::flush();

            return;
        }

        foreach ($tags as $tag) {
            Cache::tags($tag)->flush();
        }
    }

    /** Стабильный ключ из набора параметров: порядок и регистр не влияют. */
    public static function key(string $prefix, array $parts): string
    {
        $normalized = collect($parts)
            ->reject(fn ($value) => $value === null || $value === '' || $value === [])
            ->map(fn ($value) => is_array($value) ? array_values(array_map('strval', $value)) : (string) $value)
            ->sortKeys()
            ->all();

        return $prefix.':'.substr(hash('xxh128', json_encode($normalized)), 0, 24);
    }

    public static function ttl(string $name): int
    {
        return (int) config("jobflow.cache.{$name}", 0);
    }

    private static function store(string $tag): Repository
    {
        return self::taggable() ? Cache::tags($tag) : Cache::store();
    }

    private static function taggable(): bool
    {
        return Cache::getStore() instanceof TaggableStore;
    }
}
