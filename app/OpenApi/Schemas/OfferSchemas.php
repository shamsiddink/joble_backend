<?php

namespace App\OpenApi\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(schema: 'CompanyBrief', properties: [
    new OA\Property(property: 'slug', type: 'string', example: 'amudarya-tech'),
    new OA\Property(property: 'name', type: 'string', example: 'Amudarya Tech'),
    new OA\Property(property: 'logo_url', type: 'string', format: 'uri', nullable: true),
    new OA\Property(property: 'is_verified', type: 'boolean'),
])]
#[OA\Schema(schema: 'SalaryRange', description: 'Нормализованная вилка: месяц, в валюте из ?currency=', properties: [
    new OA\Property(property: 'currency', type: 'string', example: 'USD'),
    new OA\Property(property: 'period', type: 'string', example: 'month'),
    new OA\Property(property: 'min', type: 'integer', nullable: true, example: 3000),
    new OA\Property(property: 'max', type: 'integer', example: 4500),
])]
#[OA\Schema(schema: 'Salary', description: 'Вилка в том виде, как указал работодатель, плюс пересчёт', properties: [
    new OA\Property(property: 'employment_type', type: 'string', example: 'b2b'),
    new OA\Property(property: 'employment_type_name', type: 'string', example: 'B2B'),
    new OA\Property(property: 'currency', type: 'string', example: 'USD'),
    new OA\Property(property: 'amount_min', type: 'number', nullable: true, example: 3500),
    new OA\Property(property: 'amount_max', type: 'number', nullable: true, example: 5200),
    new OA\Property(property: 'period', type: 'string', enum: ['hour', 'day', 'month', 'year']),
    new OA\Property(property: 'is_gross', type: 'boolean'),
    new OA\Property(property: 'undisclosed', type: 'boolean', description: 'Тип договора указан, сумма скрыта'),
    new OA\Property(property: 'converted', nullable: true, properties: [
        new OA\Property(property: 'currency', type: 'string', example: 'UZS'),
        new OA\Property(property: 'amount_min', type: 'integer', nullable: true, example: 42194000),
        new OA\Property(property: 'amount_max', type: 'integer', nullable: true, example: 62688000),
    ], type: 'object'),
])]
#[OA\Schema(schema: 'Location', properties: [
    new OA\Property(property: 'city', type: 'string', example: 'tashkent'),
    new OA\Property(property: 'city_name', type: 'string', example: 'Ташкент'),
    new OA\Property(property: 'region', type: 'string', example: 'UZ-TK'),
    new OA\Property(property: 'address', type: 'string', nullable: true, example: 'Amir Temur 1'),
    new OA\Property(property: 'lat', type: 'number', format: 'float', example: 41.3111),
    new OA\Property(property: 'lng', type: 'number', format: 'float', example: 69.2797),
    new OA\Property(property: 'is_primary', type: 'boolean'),
])]
#[OA\Schema(schema: 'OfferCard', description: 'Карточка вакансии в ленте', properties: [
    new OA\Property(property: 'id', type: 'string', format: 'uuid', description: 'public_id'),
    new OA\Property(property: 'slug', type: 'string', example: 'senior-laravel-developer-amudarya-tech'),
    new OA\Property(property: 'title', type: 'string', example: 'Senior Laravel Developer'),
    new OA\Property(property: 'company', ref: '#/components/schemas/CompanyBrief'),
    new OA\Property(property: 'category', type: 'string', example: 'php'),
    new OA\Property(property: 'experience_level', type: 'string', enum: ['intern', 'junior', 'mid', 'senior', 'lead', 'manager']),
    new OA\Property(property: 'work_mode', type: 'string', enum: ['office', 'hybrid', 'remote']),
    new OA\Property(property: 'work_type', type: 'string', enum: ['full_time', 'part_time', 'practice', 'freelance']),
    new OA\Property(property: 'salary', ref: '#/components/schemas/SalaryRange', nullable: true),
    new OA\Property(property: 'salary_original', nullable: true, description: 'Вилка как её указал работодатель', properties: [
        new OA\Property(property: 'currency', type: 'string', example: 'USD'),
        new OA\Property(property: 'period', type: 'string', enum: ['hour', 'day', 'month', 'year']),
        new OA\Property(property: 'min', type: 'number', nullable: true, example: 2400),
        new OA\Property(property: 'max', type: 'number', nullable: true, example: 3400),
    ], type: 'object'),
    new OA\Property(property: 'employment_types', type: 'array', items: new OA\Items(type: 'string'), example: ['permanent', 'b2b']),
    new OA\Property(property: 'locations', type: 'array', items: new OA\Items(properties: [
        new OA\Property(property: 'city', type: 'string'),
        new OA\Property(property: 'city_name', type: 'string'),
        new OA\Property(property: 'lat', type: 'number'),
        new OA\Property(property: 'lng', type: 'number'),
    ])),
    new OA\Property(property: 'skills', type: 'array', items: new OA\Items(type: 'string'), example: ['PHP', 'Laravel', 'PostgreSQL']),
    new OA\Property(property: 'is_featured', type: 'boolean'),
    new OA\Property(property: 'is_bookmarked', type: 'boolean', description: 'Только при запросе с токеном'),
    new OA\Property(property: 'published_at', type: 'string', format: 'date-time', nullable: true),
    new OA\Property(property: 'expires_at', type: 'string', format: 'date-time', nullable: true, description: 'Для бейджа «N d left»'),
    new OA\Property(property: 'status', type: 'string', description: 'Только в кабинете работодателя и админке',
        enum: ['draft', 'moderation', 'published', 'paused', 'closed', 'expired', 'rejected']),
    new OA\Property(property: 'views_count', type: 'integer', description: 'Только в кабинете работодателя и админке'),
    new OA\Property(property: 'applications_count', type: 'integer', description: 'Только в кабинете работодателя и админке'),
])]
#[OA\Schema(schema: 'Offer', description: 'Полная вакансия', properties: [
    new OA\Property(property: 'id', type: 'string', format: 'uuid'),
    new OA\Property(property: 'slug', type: 'string'),
    new OA\Property(property: 'title', type: 'string'),
    new OA\Property(property: 'company', ref: '#/components/schemas/CompanyBrief'),
    new OA\Property(property: 'category', type: 'string'),
    new OA\Property(property: 'experience_level', type: 'string'),
    new OA\Property(property: 'work_mode', type: 'string'),
    new OA\Property(property: 'work_type', type: 'string'),
    new OA\Property(property: 'salary', ref: '#/components/schemas/SalaryRange', nullable: true),
    new OA\Property(property: 'description', type: 'string', description: 'Markdown'),
    new OA\Property(property: 'salaries', type: 'array', items: new OA\Items(ref: '#/components/schemas/Salary')),
    new OA\Property(property: 'locations', type: 'array', items: new OA\Items(ref: '#/components/schemas/Location')),
    new OA\Property(property: 'skills', type: 'array', items: new OA\Items(ref: '#/components/schemas/Skill')),
    new OA\Property(property: 'apply', properties: [
        new OA\Property(property: 'method', type: 'string', enum: ['internal', 'external', 'email']),
        new OA\Property(property: 'url', type: 'string', format: 'uri', nullable: true),
        new OA\Property(property: 'email', type: 'string', format: 'email', nullable: true),
    ], type: 'object'),
    new OA\Property(property: 'is_featured', type: 'boolean'),
    new OA\Property(property: 'is_bookmarked', type: 'boolean'),
    new OA\Property(property: 'published_at', type: 'string', format: 'date-time', nullable: true),
    new OA\Property(property: 'expires_at', type: 'string', format: 'date-time', nullable: true),
    new OA\Property(property: 'status', type: 'string', description: 'Поля ниже — только для работодателя и админа'),
    new OA\Property(property: 'rejection_reason', type: 'string', nullable: true),
    new OA\Property(property: 'views_count', type: 'integer'),
    new OA\Property(property: 'applications_count', type: 'integer'),
    new OA\Property(property: 'featured_until', type: 'string', format: 'date-time', nullable: true),
    new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
    new OA\Property(property: 'updated_at', type: 'string', format: 'date-time'),
])]
#[OA\Schema(schema: 'OfferCardPage', allOf: [
    new OA\Schema(ref: '#/components/schemas/Paginated'),
    new OA\Schema(properties: [
        new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/OfferCard')),
    ]),
])]
#[OA\Schema(schema: 'Facets', description: 'Каждый фасет считается со всеми фильтрами, кроме своего', properties: [
    new OA\Property(property: 'total', type: 'integer', example: 2823),
    new OA\Property(property: 'with_salary', type: 'integer', example: 2306),
    new OA\Property(property: 'category', type: 'object', example: ['javascript' => 315, 'banking' => 111],
        additionalProperties: new OA\AdditionalProperties(type: 'integer')),
    new OA\Property(property: 'region', type: 'object', example: ['UZ-TK' => 1415, 'UZ-SA' => 236],
        additionalProperties: new OA\AdditionalProperties(type: 'integer')),
    new OA\Property(property: 'work_mode', type: 'object', example: ['office' => 1270, 'hybrid' => 1066, 'remote' => 487],
        additionalProperties: new OA\AdditionalProperties(type: 'integer')),
    new OA\Property(property: 'experience', type: 'object', example: ['junior' => 510, 'mid' => 1080],
        additionalProperties: new OA\AdditionalProperties(type: 'integer')),
    new OA\Property(property: 'work_type', type: 'object', additionalProperties: new OA\AdditionalProperties(type: 'integer')),
    new OA\Property(property: 'employment_type', type: 'object', example: ['permanent' => 2090, 'b2b' => 690],
        additionalProperties: new OA\AdditionalProperties(type: 'integer')),
    new OA\Property(property: 'published_within', type: 'object', example: ['1' => 95, '3' => 280, '7' => 660, '14' => 1320, '30' => 2823],
        additionalProperties: new OA\AdditionalProperties(type: 'integer')),
])]
#[OA\Schema(schema: 'MapCluster', properties: [
    new OA\Property(property: 'type', type: 'string', enum: ['cluster']),
    new OA\Property(property: 'lat', type: 'number', example: 41.3137),
    new OA\Property(property: 'lng', type: 'number', example: 69.2874),
    new OA\Property(property: 'count', type: 'integer', example: 164),
    new OA\Property(property: 'category', type: 'string', nullable: true, description: 'Самая частая категория в кластере', example: 'javascript'),
    new OA\Property(property: 'sample', type: 'array', description: 'До 5 public_id', items: new OA\Items(type: 'string', format: 'uuid')),
])]
#[OA\Schema(schema: 'MapOffer', properties: [
    new OA\Property(property: 'type', type: 'string', enum: ['offer']),
    new OA\Property(property: 'id', type: 'string', format: 'uuid'),
    new OA\Property(property: 'title', type: 'string'),
    new OA\Property(property: 'company', type: 'string'),
    new OA\Property(property: 'category', type: 'string', description: 'slug категории — иконка на карте', example: 'banking'),
    new OA\Property(property: 'lat', type: 'number'),
    new OA\Property(property: 'lng', type: 'number'),
    new OA\Property(property: 'salary_min_uzs', type: 'integer', nullable: true),
    new OA\Property(property: 'salary_max_uzs', type: 'integer', nullable: true),
])]
#[OA\Schema(schema: 'OfferInput', description: 'POST — обязательные поля отмечены; PUT — любые поля частично (company_id менять нельзя)',
    required: ['company_id', 'title', 'description', 'category', 'experience_level', 'work_mode', 'salaries'], properties: [
        new OA\Property(property: 'company_id', type: 'integer', example: 1),
        new OA\Property(property: 'title', type: 'string', maxLength: 200, example: 'Senior Laravel Developer (Banking)'),
        new OA\Property(property: 'description', type: 'string', description: 'Markdown, 20–20000 символов',
            example: 'Разработка платёжных сервисов на Laravel и PostgreSQL для банка.'),
        new OA\Property(property: 'category', type: 'string', example: 'banking'),
        new OA\Property(property: 'experience_level', type: 'string', enum: ['intern', 'junior', 'mid', 'senior', 'lead', 'manager'], example: 'senior'),
        new OA\Property(property: 'work_mode', type: 'string', enum: ['office', 'hybrid', 'remote'], example: 'hybrid'),
        new OA\Property(property: 'work_type', type: 'string', enum: ['full_time', 'part_time', 'practice', 'freelance'], default: 'full_time'),
        new OA\Property(property: 'apply_method', type: 'string', enum: ['internal', 'external', 'email'], default: 'internal'),
        new OA\Property(property: 'apply_url', type: 'string', format: 'uri', description: 'Обязателен при apply_method=external'),
        new OA\Property(property: 'apply_email', type: 'string', format: 'email', description: 'Обязателен при apply_method=email'),
        new OA\Property(property: 'salaries', type: 'array', minItems: 1, maxItems: 4, items: new OA\Items(
            required: ['employment_type'], properties: [
                new OA\Property(property: 'employment_type', type: 'string', example: 'permanent'),
                new OA\Property(property: 'currency', type: 'string', enum: ['UZS', 'USD', 'EUR'], default: 'UZS', example: 'USD'),
                new OA\Property(property: 'amount_min', type: 'number', nullable: true, example: 3000),
                new OA\Property(property: 'amount_max', type: 'number', nullable: true, example: 4500),
                new OA\Property(property: 'period', type: 'string', enum: ['hour', 'day', 'month', 'year'], default: 'month'),
                new OA\Property(property: 'is_gross', type: 'boolean', default: true),
            ])),
        new OA\Property(property: 'locations', type: 'array', maxItems: 10,
            description: 'Обязательны, если work_mode ≠ remote. Первая — основная. Без lat/lng берутся координаты города',
            items: new OA\Items(required: ['city'], properties: [
                new OA\Property(property: 'city', type: 'string', example: 'tashkent'),
                new OA\Property(property: 'address', type: 'string', example: 'Amir Temur 1'),
                new OA\Property(property: 'lat', type: 'number', minimum: 37, maximum: 46, example: 41.3111),
                new OA\Property(property: 'lng', type: 'number', minimum: 55, maximum: 74, example: 69.2797),
            ])),
        new OA\Property(property: 'skills', type: 'array', maxItems: 15, items: new OA\Items(required: ['slug'], properties: [
            new OA\Property(property: 'slug', type: 'string', example: 'laravel'),
            new OA\Property(property: 'level', type: 'integer', minimum: 1, maximum: 5, default: 3),
            new OA\Property(property: 'is_required', type: 'boolean', default: true),
        ])),
    ])]
class OfferSchemas {}
