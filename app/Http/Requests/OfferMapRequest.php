<?php

namespace App\Http\Requests;

class OfferMapRequest extends OfferFilterRequest
{
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'bbox' => ['nullable', 'string', 'regex:/^-?\d+(\.\d+)?(,-?\d+(\.\d+)?){3}$/'],
            'zoom' => ['nullable', 'integer', 'min:0', 'max:22'],
            'limit' => ['nullable', 'integer', 'min:50', 'max:2000'],
            'fields' => ['nullable', 'in:full,minimal'],
        ]);
    }

    public function filters(): array
    {
        return collect(parent::filters())->except(['zoom', 'limit', 'fields', 'sort'])->all();
    }
}
