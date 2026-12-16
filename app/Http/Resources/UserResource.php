<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'email' => $this->email,
            'phone' => $this->phone,
            'full_name' => $this->full_name,
            'locale' => $this->locale,
            'is_admin' => $this->is_admin,
            'email_verified' => $this->email_verified_at !== null,
            // false — пароля нет или им нельзя входить (сотрудник банка, вход через соцсеть):
            // при удалении аккаунта пароль не спрашиваем
            'has_password' => $this->usesPassword(),
            // code — сотрудник банка, входит только по коду на корпоративную почту
            'sign_in' => $this->isBankStaff() ? 'code' : 'any',
            'companies' => $this->whenLoaded('companies', fn () => $this->companies->map(fn ($c) => [
                'id' => $c->id,
                'slug' => $c->slug,
                'name' => $c->name,
                'role' => $c->pivot->role,
            ])),
            'has_candidate_profile' => $this->when($this->relationLoaded('candidateProfile'), fn () => $this->candidateProfile !== null),
            'created_at' => $this->created_at,
        ];
    }
}
