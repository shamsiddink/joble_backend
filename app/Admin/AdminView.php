<?php

namespace App\Admin;

use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;

/** Мелкие помощники шаблонов: ячейки таблицы, опции выпадающих списков, превью файла. */
class AdminView
{
    /** Значение поля в виде строки для input. */
    public static function raw(mixed $value): string
    {
        if ($value instanceof BackedEnum) {
            return (string) $value->value;
        }

        return is_scalar($value) ? (string) $value : '';
    }

    /** Ячейка списка: флажки, даты, связи и логотипы показываем по-человечески. */
    public static function cell(Model $record, string $column): HtmlString
    {
        if ($column === 'logo_preview') {
            return self::filePreview($record, 'logo_file_id');
        }

        if (str_ends_with($column, '_ru')) {
            $name = $record->{substr($column, 0, -3)};

            return new HtmlString(e(is_array($name) ? ($name['ru'] ?? reset($name)) : (string) $name));
        }

        $value = $record->{$column};

        // «Команда 3 / 5» у компании ведёт к списку её участников
        if ($column === 'team_size' && $record instanceof \App\Models\Company) {
            return new HtmlString('<a href="'.e(route('admin.resource.index', ['company-members', 'company_id' => $record->id])).'">'.e($value).'</a>');
        }

        if ($value instanceof Model) {
            $value = $value->name ?? $value->full_name ?? $value->title ?? $value->slug ?? $value->code;
        }
        if ($value instanceof BackedEnum) {
            $value = $value->value;
        }
        if ($value instanceof Carbon) {
            return new HtmlString('<span class="muted">'.$value->format('d.m.Y H:i').'</span>');
        }
        if (is_bool($value)) {
            return new HtmlString($value
                ? '<span class="pill pill-green">да</span>'
                : '<span class="pill">нет</span>');
        }
        if ($value === null || $value === '') {
            return new HtmlString('<span class="muted">—</span>');
        }
        if (in_array($column, ['status', 'visibility', 'plan', 'billing_period'], true)) {
            $tone = in_array($value, ['published', 'active', 'paid', 'hired', 'approved', 'accepted', 'connected'], true) ? ' pill-green'
                : (in_array($value, ['moderation', 'pending_payment', 'new', 'pending_review', 'pending', 'in_progress'], true) ? ' pill-accent' : '');
            // Русские подписи статусов — из константы STATUS_LABELS модели, если она есть
            $label = defined($record::class.'::STATUS_LABELS') ? ($record::STATUS_LABELS[$value] ?? $value) : $value;

            return new HtmlString('<span class="pill'.$tone.'">'.e($label).'</span>');
        }

        return new HtmlString(e(is_array($value) ? implode(', ', $value) : (string) $value));
    }

    /** Варианты фильтра берём из самих данных — без ручных списков. */
    public static function filterOptions(AdminResource $definition, string $column): array
    {
        return $definition->model::query()
            ->select($column)
            ->distinct()
            ->whereNotNull($column)
            ->orderBy($column)
            ->limit(50)
            ->pluck($column)
            ->mapWithKeys(function ($value) use ($definition, $column) {
                $label = match ($column) {
                    'bank_id' => optional($definition->model::query()->getModel()->bank()->getRelated()::find($value))->full_name,
                    'company_id' => \App\Models\Company::find($value)?->name,
                    default => null,
                };

                return [self::raw($value) => $label ?? self::raw($value)];
            })
            ->all();
    }

    /** Опции для поля-связи: id => подпись. */
    public static function relationOptions(array $field): array
    {
        $model = $field['relation'];
        $labelField = $field['labelField'] ?? 'name';

        return $model::query()
            ->orderBy($labelField === 'name' ? 'id' : $labelField)
            ->limit(500)
            ->get()
            ->mapWithKeys(function (Model $record) use ($labelField) {
                $label = $record->{$labelField};

                return [$record->getKey() => is_array($label) ? ($label['ru'] ?? reset($label)) : (string) $label];
            })
            ->all();
    }

    /** Превью логотипа: загруженный файл, файл фронта или монограмма. */
    public static function filePreview(Model $record, string $field): HtmlString
    {
        $fileId = $record->{$field} ?? null;

        if ($fileId && ($route = self::fileRoute($record))) {
            return new HtmlString('<img class="logo-box" src="'.e($route).'" alt="">');
        }

        $label = mb_substr((string) ($record->name ?? $record->slug ?? '?'), 0, 2);

        return new HtmlString('<span class="logo-box">'.e(mb_strtoupper($label)).'</span>');
    }

    private static function fileRoute(Model $record): ?string
    {
        return match (true) {
            $record instanceof \App\Models\Bank => route('banks.logo', $record->slug),
            $record instanceof \App\Models\Company => route('files.logo', $record->slug),
            default => null,
        };
    }
}
