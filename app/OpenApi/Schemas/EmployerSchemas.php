<?php

namespace App\OpenApi\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(schema: 'Company', properties: [
    new OA\Property(property: 'id', type: 'integer', example: 2),
    new OA\Property(property: 'slug', type: 'string', example: 'amudarya-tech'),
    new OA\Property(property: 'name', type: 'string', example: 'Amudarya Tech'),
    new OA\Property(property: 'logo_url', type: 'string', format: 'uri', nullable: true, description: 'Свой логотип компании; если пусто — используйте знак банка'),
    new OA\Property(property: 'bank', nullable: true, description: 'Банк компании: знак и цвет для запасного логотипа', properties: [
        new OA\Property(property: 'slug', type: 'string', example: 'nbu'),
        new OA\Property(property: 'name', type: 'string', example: 'НБУ'),
        new OA\Property(property: 'full_name', type: 'string'),
        new OA\Property(property: 'logo', type: 'string', example: 'nbu.png'),
        new OA\Property(property: 'color', type: 'string', example: '#1c4a8f'),
    ], type: 'object'),
    new OA\Property(property: 'website', type: 'string', nullable: true),
    new OA\Property(property: 'description', type: 'string', nullable: true),
    new OA\Property(property: 'size_range', type: 'string', nullable: true, enum: ['1-10', '11-50', '51-200', '201-1000', '1000+']),
    new OA\Property(property: 'is_verified', type: 'boolean'),
    new OA\Property(property: 'active_offers_count', type: 'integer'),
    new OA\Property(property: 'legal_name', type: 'string', nullable: true, description: 'Поля ниже — только в кабинете работодателя'),
    new OA\Property(property: 'tin', type: 'string', nullable: true, description: 'СТИР (ИНН), 9 цифр'),
    new OA\Property(property: 'status', type: 'string', enum: ['pending', 'active', 'blocked']),
    new OA\Property(property: 'role', type: 'string', enum: ['owner', 'admin', 'recruiter']),
    new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
])]
#[OA\Schema(schema: 'CompanyInput', properties: [
    new OA\Property(property: 'name', type: 'string', maxLength: 150, example: 'Registan Labs', description: 'Обязательно при создании'),
    new OA\Property(property: 'slug', type: 'string', description: 'По умолчанию генерируется из name'),
    new OA\Property(property: 'legal_name', type: 'string', nullable: true, example: '"Registan Labs" MChJ'),
    new OA\Property(property: 'tin', type: 'string', nullable: true, pattern: '^\d{9}$', example: '123456789'),
    new OA\Property(property: 'website', type: 'string', format: 'uri', nullable: true),
    new OA\Property(property: 'description', type: 'string', nullable: true),
    new OA\Property(property: 'size_range', type: 'string', nullable: true, enum: ['1-10', '11-50', '51-200', '201-1000', '1000+']),
])]
#[OA\Schema(schema: 'Member', properties: [
    new OA\Property(property: 'user_id', type: 'integer'),
    new OA\Property(property: 'full_name', type: 'string'),
    new OA\Property(property: 'email', type: 'string', format: 'email'),
    new OA\Property(property: 'role', type: 'string', enum: ['owner', 'admin', 'recruiter']),
    new OA\Property(property: 'added_at', type: 'string', format: 'date-time'),
])]
#[OA\Schema(schema: 'Order', properties: [
    new OA\Property(property: 'id', type: 'integer'),
    new OA\Property(property: 'company_id', type: 'integer'),
    new OA\Property(property: 'offer_id', type: 'string', format: 'uuid', nullable: true),
    new OA\Property(property: 'plan', type: 'string', example: 'pro'),
    new OA\Property(property: 'amount_uzs', type: 'integer', example: 990000),
    new OA\Property(property: 'status', type: 'string', enum: ['pending', 'paid', 'failed', 'cancelled', 'refunded']),
    new OA\Property(property: 'provider', type: 'string', nullable: true, enum: ['payme', 'click', 'uzum', 'invoice']),
    new OA\Property(property: 'paid_at', type: 'string', format: 'date-time', nullable: true),
    new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
])]
#[OA\Schema(schema: 'OfferStats', properties: [
    new OA\Property(property: 'data', type: 'array', items: new OA\Items(properties: [
        new OA\Property(property: 'day', type: 'string', format: 'date'),
        new OA\Property(property: 'views', type: 'integer'),
        new OA\Property(property: 'apply_clicks', type: 'integer'),
        new OA\Property(property: 'bookmarks', type: 'integer'),
    ])),
    new OA\Property(property: 'meta', properties: [
        new OA\Property(property: 'views_total', type: 'integer'),
        new OA\Property(property: 'applications_total', type: 'integer'),
    ], type: 'object'),
])]
#[OA\Schema(schema: 'AuditLogEntry', properties: [
    new OA\Property(property: 'id', type: 'integer'),
    new OA\Property(property: 'actor', nullable: true, properties: [
        new OA\Property(property: 'id', type: 'integer'),
        new OA\Property(property: 'email', type: 'string'),
    ], type: 'object'),
    new OA\Property(property: 'entity_type', type: 'string', example: 'offer'),
    new OA\Property(property: 'entity_id', type: 'integer'),
    new OA\Property(property: 'action', type: 'string', example: 'moderation.approved'),
    new OA\Property(property: 'changes', type: 'object', nullable: true),
    new OA\Property(property: 'ip', type: 'string', nullable: true),
    new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
])]
class EmployerSchemas {}
