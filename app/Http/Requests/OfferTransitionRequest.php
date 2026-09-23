<?php

namespace App\Http\Requests;

use App\Enums\OfferStatus;
use Illuminate\Foundation\Http\FormRequest;

class OfferTransitionRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'action' => ['required', 'in:'.implode(',', array_keys(OfferStatus::employerTransitions()))],
        ];
    }
}
