<?php

namespace App\Models\Concerns;

/**
 * Модели со справочным полем name jsonb {"uz": "...", "ru": "...", "en": "..."}.
 */
trait HasLocalizedName
{
    public function initializeHasLocalizedName(): void
    {
        $this->mergeCasts(['name' => 'array']);
    }

    public function localizedName(?string $locale = null): ?string
    {
        $name = $this->name ?? [];
        $locale ??= app()->getLocale();

        return $name[$locale] ?? $name['en'] ?? $name['ru'] ?? (reset($name) ?: null);
    }
}
