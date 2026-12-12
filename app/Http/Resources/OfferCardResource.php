<?php

namespace App\Http\Resources;

use App\Models\Bank;
use App\Services\CurrencyConverter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Карточка в ленте: минимум полей для списка и карты.
 *
 * @mixin \App\Models\Offer
 */
class OfferCardResource extends JsonResource
{
    public static function displayCurrency(Request $request): string
    {
        $currency = strtoupper((string) $request->query('currency', 'UZS'));

        return app(CurrencyConverter::class)->supports($currency) ? $currency : 'UZS';
    }

    public function toArray(Request $request): array
    {
        $fx = app(CurrencyConverter::class);
        $currency = self::displayCurrency($request);
        $bookmarked = $request->attributes->get('bookmarked_ids');

        return [
            'id' => $this->public_id,
            'slug' => $this->slug,
            'title' => $this->title,
            'company' => [
                'slug' => $this->company->slug,
                'name' => $this->company->name,
                'logo_url' => $this->company->logo_file_id ? route('files.logo', $this->company->slug) : null,
                'is_verified' => $this->company->verified_at !== null,
                // Банк из справочника, который выбрал рекрутер: фронт берёт по нему логотип и цвет
                'bank_key' => Bank::slugById($this->company->bank_id),
            ],
            'category' => $this->category->slug,
            // Банк вакансии: лента направлений и логотип на карте
            'bank' => $this->whenLoaded('bank', fn () => $this->bank ? [
                'slug' => $this->bank->slug,
                'name' => $this->bank->name,
                'full_name' => $this->bank->full_name,
                'logo' => $this->bank->logo,
                'color' => $this->bank->color,
            ] : null),
            'experience_level' => $this->experience_level,
            'work_mode' => $this->work_mode,
            'work_type' => $this->work_type,
            // Вилка в том виде, как её указал работодатель (для режима «как в вакансии»)
            'salary_original' => $this->whenLoaded('salaries', function () {
                $row = $this->salaries->first(fn ($s) => $s->amount_min !== null || $s->amount_max !== null);

                return $row ? [
                    'currency' => trim($row->currency_code),
                    'period' => $row->period,
                    'min' => $row->amount_min,
                    'max' => $row->amount_max,
                ] : null;
            }),
            // Типы договоров вакансии — в подвале карточки
            'employment_types' => $this->whenLoaded('salaries', fn () => $this->salaries
                ->map(fn ($s) => $s->employmentType->code)->values()),
            // Нормализованная вилка: месяц, в валюте из ?currency=
            'salary' => $this->salary_max_uzs === null ? null : [
                'currency' => $currency,
                'period' => 'month',
                'min' => $fx->round($fx->convert($this->salary_min_uzs, 'UZS', $currency), $currency),
                'max' => $fx->round($fx->convert($this->salary_max_uzs, 'UZS', $currency), $currency),
            ],
            'locations' => $this->locations->map(fn ($l) => [
                'city' => $l->city->slug,
                'city_name' => $l->city->localizedName(),
                'lat' => $l->lat,
                'lng' => $l->lng,
            ]),
            'skills' => $this->skills->take(5)->pluck('name'),
            'is_featured' => $this->isFeatured(),
            // Спецпредложение (рамка в цвете банка, выгоды, карусель над лентой) — null, если не продвигается
            'promotion' => $this->promotion(),
            'is_bookmarked' => $this->when(is_array($bookmarked), fn () => in_array($this->id, $bookmarked, true)),
            'published_at' => $this->published_at,
            'expires_at' => $this->expires_at,
            // Кабинет работодателя и админка видят служебные поля
            $this->mergeWhen($request->is('api/v1/employer/*', 'api/v1/admin/*'), fn () => [
                'status' => $this->status,
                'views_count' => $this->views_count,
                'applications_count' => $this->applications_count,
            ]),
        ];
    }
}
