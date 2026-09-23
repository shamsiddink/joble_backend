<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\User */
class MemberResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'user_id' => $this->id,
            'full_name' => $this->full_name,
            'email' => $this->email,
            'role' => $this->pivot->role,
            'added_at' => $this->pivot->created_at,
        ];
    }
}
