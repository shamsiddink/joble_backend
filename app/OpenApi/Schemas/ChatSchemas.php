<?php

namespace App\OpenApi\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(schema: 'Conversation', description: 'Переписка по отклику', properties: [
    new OA\Property(property: 'id', type: 'integer'),
    new OA\Property(property: 'application_id', type: 'integer'),
    new OA\Property(property: 'offer', properties: [
        new OA\Property(property: 'id', type: 'string', format: 'uuid'),
        new OA\Property(property: 'title', type: 'string'),
        new OA\Property(property: 'status', type: 'string'),
    ], type: 'object'),
    new OA\Property(property: 'company', properties: [
        new OA\Property(property: 'slug', type: 'string'),
        new OA\Property(property: 'name', type: 'string'),
    ], type: 'object'),
    new OA\Property(property: 'candidate', nullable: true, description: 'Только для работодателя', properties: [
        new OA\Property(property: 'id', type: 'integer'),
        new OA\Property(property: 'full_name', type: 'string'),
    ], type: 'object'),
    new OA\Property(property: 'status', type: 'string', enum: ['sent', 'viewed', 'invited', 'rejected', 'withdrawn'],
        description: 'Состояние отклика в понятных кандидату терминах'),
    new OA\Property(property: 'unread', type: 'integer'),
    new OA\Property(property: 'last_message_at', type: 'string', format: 'date-time', nullable: true),
])]
#[OA\Schema(schema: 'ChatMessage', properties: [
    new OA\Property(property: 'id', type: 'integer'),
    new OA\Property(property: 'author', type: 'string', enum: ['candidate', 'employer', 'system']),
    new OA\Property(property: 'body', type: 'string'),
    new OA\Property(property: 'meta', type: 'object', description: 'У системных — статус отклика'),
    new OA\Property(property: 'mine', type: 'boolean'),
    new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
])]
class ChatSchemas {}
