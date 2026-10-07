<?php

namespace App\Http\Resources;

use App\Services\ChatService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Conversation */
class ConversationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $isCandidate = $this->candidate_user_id === $request->user()?->id;

        return [
            'id' => $this->id,
            'application_id' => $this->application_id,
            'offer' => [
                'id' => $this->offer?->public_id,
                'title' => $this->offer?->title,
                'status' => $this->offer?->status,
            ],
            'company' => [
                'slug' => $this->company?->slug,
                'name' => $this->company?->name,
            ],
            'candidate' => $isCandidate ? null : [
                'id' => $this->candidate_user_id,
                // Анонимный отклик: имя появится после согласия кандидата
                'full_name' => $this->application?->anonymous && $this->application?->revealed_at === null
                    ? 'Кандидат скрыл имя'
                    : $this->candidate?->full_name,
            ],
            'status' => ChatService::publicStatus($this->application?->status?->value),
            'unread' => $isCandidate ? $this->candidate_unread : $this->employer_unread,
            'last_message_at' => $this->last_message_at,
            'last_message' => $this->whenLoaded('messages', fn () => optional($this->messages->first())->body),
        ];
    }
}
