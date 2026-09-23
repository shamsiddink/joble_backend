<?php

namespace App\Http\Resources;

use App\Services\CurrencyConverter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Строка зарплаты в исходной валюте + пересчёт в валюту из ?currency= (UZS по умолчанию).
 *
 * @mixin \App\Models\OfferSalary
 */
class SalaryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $fx = app(CurrencyConverter::class);
        $target = OfferCardResource::displayCurrency($request);
        $undisclosed = $this->amount_min === null && $this->amount_max === null;

        return [
            'employment_type' => $this->employmentType->code,
            'employment_type_name' => $this->employmentType->localizedName(),
            'currency' => trim($this->currency_code),
            'amount_min' => $this->amount_min,
            'amount_max' => $this->amount_max,
            'period' => $this->period,
            'is_gross' => $this->is_gross,
            'undisclosed' => $undisclosed,
            'converted' => $undisclosed ? null : [
                'currency' => $target,
                'amount_min' => $fx->round($fx->convert($this->amount_min, $this->currency_code, $target), $target),
                'amount_max' => $fx->round($fx->convert($this->amount_max, $this->currency_code, $target), $target),
            ],
        ];
    }
}
