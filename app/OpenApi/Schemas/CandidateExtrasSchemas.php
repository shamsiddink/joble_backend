<?php

namespace App\OpenApi\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(schema: 'Privacy', description: 'Анонимный режим кандидата', properties: [
    new OA\Property(property: 'anonymous', type: 'boolean', description: 'Скрывать имя и контакты в откликах до согласия'),
    new OA\Property(property: 'hidden_banks', type: 'array', items: new OA\Items(type: 'string'), example: ['turonbank']),
])]
#[OA\Schema(schema: 'InterviewStory', description: 'История собеседования', required: ['role'], properties: [
    new OA\Property(property: 'id', type: 'integer'),
    new OA\Property(property: 'role', type: 'string', example: 'Backend developer'),
    new OA\Property(property: 'stages', type: 'array', items: new OA\Items(type: 'string'), example: ['HR', 'Техническое']),
    new OA\Property(property: 'questions', type: 'string', nullable: true),
    new OA\Property(property: 'difficulty', type: 'integer', minimum: 1, maximum: 5),
    new OA\Property(property: 'result', type: 'string', nullable: true, example: 'offer'),
    new OA\Property(property: 'at', type: 'string', format: 'date-time'),
])]
class CandidateExtrasSchemas {}
