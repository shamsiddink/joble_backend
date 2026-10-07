<?php

namespace App\Admin;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Описание раздела админки: какие колонки показывать в списке,
 * какие поля редактировать и что можно делать с записью.
 */
class AdminResource
{
    /**
     * @param  class-string<Model>  $model
     * @param  array<string, string>  $columns  поле => заголовок в таблице
     * @param  list<array<string, mixed>>  $fields  поля формы
     * @param  list<string>  $searchable  колонки для поиска
     * @param  array<string, string>  $actions  действие => подпись кнопки
     */
    public function __construct(
        public readonly string $key,
        public readonly string $title,
        public readonly string $model,
        public readonly array $columns,
        public readonly array $fields = [],
        public readonly array $searchable = [],
        public readonly array $actions = [],
        public readonly bool $canCreate = false,
        public readonly bool $canDelete = false,
        public readonly bool $canEdit = true,
        public readonly string $orderBy = 'id',
        public readonly string $orderDirection = 'desc',
        /** @var list<string> */
        public readonly array $with = [],
        /** @var array<string, string> фильтр => колонка */
        public readonly array $filters = [],
    ) {}

    public function query(): Builder
    {
        return $this->model::query()->with($this->with);
    }

    public function label(Model $record): string
    {
        foreach (['name', 'full_name', 'title', 'email', 'slug', 'number', 'code'] as $field) {
            $value = $record->{$field} ?? null;

            // Переводимые названия лежат массивом {"uz": ..., "ru": ...}
            if (is_array($value)) {
                $value = $value['ru'] ?? reset($value);
            }

            if (filled($value)) {
                return (string) $value;
            }
        }

        return "#{$record->getKey()}";
    }
}
