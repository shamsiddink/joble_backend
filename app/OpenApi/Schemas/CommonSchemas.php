<?php

namespace App\OpenApi\Schemas;

use OpenApi\Attributes as OA;

// ---------- Ошибки и пагинация ----------
#[OA\Schema(schema: 'Error', required: ['message'], properties: [
    new OA\Property(property: 'message', type: 'string', example: 'This action is unauthorized.'),
])]
#[OA\Schema(schema: 'ValidationError', required: ['message', 'errors'], properties: [
    new OA\Property(property: 'message', type: 'string', example: 'The title field is required. (and 1 more error)'),
    new OA\Property(property: 'errors', type: 'object', example: ['title' => ['The title field is required.']],
        additionalProperties: new OA\AdditionalProperties(type: 'array', items: new OA\Items(type: 'string'))),
])]
#[OA\Schema(schema: 'PaginationLinks', properties: [
    new OA\Property(property: 'first', type: 'string', format: 'uri'),
    new OA\Property(property: 'last', type: 'string', format: 'uri'),
    new OA\Property(property: 'prev', type: 'string', format: 'uri', nullable: true),
    new OA\Property(property: 'next', type: 'string', format: 'uri', nullable: true),
])]
#[OA\Schema(schema: 'PaginationMeta', properties: [
    new OA\Property(property: 'current_page', type: 'integer', example: 1),
    new OA\Property(property: 'from', type: 'integer', nullable: true, example: 1),
    new OA\Property(property: 'last_page', type: 'integer', example: 142),
    new OA\Property(property: 'path', type: 'string', format: 'uri'),
    new OA\Property(property: 'per_page', type: 'integer', example: 20),
    new OA\Property(property: 'to', type: 'integer', nullable: true, example: 20),
    new OA\Property(property: 'total', type: 'integer', example: 2823),
    new OA\Property(property: 'links', type: 'array', items: new OA\Items(type: 'object')),
])]
#[OA\Schema(schema: 'Paginated', properties: [
    new OA\Property(property: 'links', ref: '#/components/schemas/PaginationLinks'),
    new OA\Property(property: 'meta', ref: '#/components/schemas/PaginationMeta'),
])]
class CommonSchemas {}
