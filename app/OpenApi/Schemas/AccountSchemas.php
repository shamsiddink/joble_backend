<?php

namespace App\OpenApi\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(schema: 'User', properties: [
    new OA\Property(property: 'id', type: 'integer', example: 2),
    new OA\Property(property: 'email', type: 'string', format: 'email', example: 'employer@jobflow.uz'),
    new OA\Property(property: 'phone', type: 'string', nullable: true),
    new OA\Property(property: 'full_name', type: 'string', example: 'Aziza Karimova'),
    new OA\Property(property: 'locale', type: 'string', enum: ['uz', 'ru', 'en']),
    new OA\Property(property: 'is_admin', type: 'boolean'),
    new OA\Property(property: 'email_verified', type: 'boolean'),
    new OA\Property(property: 'has_password', type: 'boolean', description: 'false — входить паролем нельзя (пароля нет, вход через соцсеть или сотрудник банка); при удалении аккаунта пароль не нужен'),
    new OA\Property(property: 'sign_in', type: 'string', enum: ['code', 'any'], description: 'code — сотрудник банка: входит только по коду на корпоративную почту'),
    new OA\Property(property: 'companies', type: 'array', items: new OA\Items(properties: [
        new OA\Property(property: 'id', type: 'integer'),
        new OA\Property(property: 'slug', type: 'string'),
        new OA\Property(property: 'name', type: 'string'),
        new OA\Property(property: 'role', type: 'string', enum: ['owner', 'admin', 'recruiter']),
    ])),
    new OA\Property(property: 'has_candidate_profile', type: 'boolean'),
    new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
])]
#[OA\Schema(schema: 'AuthToken', properties: [
    new OA\Property(property: 'token', type: 'string', example: '1|pYk8bQ...'),
    new OA\Property(property: 'token_type', type: 'string', example: 'Bearer'),
    new OA\Property(property: 'user', ref: '#/components/schemas/User'),
    new OA\Property(property: 'is_new', type: 'boolean', description: 'true — аккаунт только что создан (вход по коду или через соцсеть)'),
])]
#[OA\Schema(schema: 'FileInfo', properties: [
    new OA\Property(property: 'name', type: 'string', example: 'cv.pdf'),
    new OA\Property(property: 'mime', type: 'string', example: 'application/pdf'),
    new OA\Property(property: 'size_bytes', type: 'integer', example: 184320),
])]
#[OA\Schema(schema: 'Profile', properties: [
    new OA\Property(property: 'headline', type: 'string', nullable: true, example: 'Backend developer (PHP, Python)'),
    new OA\Property(property: 'experience_level', type: 'string', nullable: true),
    new OA\Property(property: 'city', type: 'string', nullable: true, example: 'tashkent'),
    new OA\Property(property: 'desired_salary', type: 'number', nullable: true, example: 2000),
    new OA\Property(property: 'desired_currency', type: 'string', nullable: true, example: 'USD'),
    new OA\Property(property: 'open_to_remote', type: 'boolean'),
    new OA\Property(property: 'about', type: 'string', nullable: true),
    new OA\Property(property: 'links', type: 'object', example: ['github' => 'https://github.com/example']),
    new OA\Property(property: 'skills', type: 'array', items: new OA\Items(ref: '#/components/schemas/Skill')),
    new OA\Property(property: 'cv', nullable: true, allOf: [
        new OA\Schema(ref: '#/components/schemas/FileInfo'),
        new OA\Schema(properties: [new OA\Property(property: 'uploaded_at', type: 'string', format: 'date-time')]),
    ]),
    new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', nullable: true),
])]
#[OA\Schema(schema: 'ProfileInput', description: 'Все поля необязательные — передавайте только изменяемые', properties: [
    new OA\Property(property: 'full_name', type: 'string'),
    new OA\Property(property: 'phone', type: 'string', nullable: true),
    new OA\Property(property: 'locale', type: 'string', enum: ['uz', 'ru', 'en']),
    new OA\Property(property: 'headline', type: 'string', nullable: true, example: 'Senior PHP developer'),
    new OA\Property(property: 'experience_level', type: 'string', enum: ['intern', 'junior', 'mid', 'senior', 'lead', 'manager']),
    new OA\Property(property: 'city', type: 'string', nullable: true, example: 'samarkand'),
    new OA\Property(property: 'desired_salary', type: 'number', nullable: true, example: 2500),
    new OA\Property(property: 'desired_currency', type: 'string', enum: ['UZS', 'USD', 'EUR'], example: 'USD'),
    new OA\Property(property: 'open_to_remote', type: 'boolean'),
    new OA\Property(property: 'about', type: 'string', nullable: true),
    new OA\Property(property: 'links', type: 'object', example: ['telegram' => '@jamshid'],
        additionalProperties: new OA\AdditionalProperties(type: 'string')),
    new OA\Property(property: 'skills', type: 'array', description: 'Полностью заменяет список навыков', items: new OA\Items(properties: [
        new OA\Property(property: 'slug', type: 'string', example: 'php'),
        new OA\Property(property: 'level', type: 'integer', minimum: 1, maximum: 5, example: 5),
    ])),
])]
#[OA\Schema(schema: 'ApplicationEvent', properties: [
    new OA\Property(property: 'from_status', type: 'string', nullable: true),
    new OA\Property(property: 'to_status', type: 'string'),
    new OA\Property(property: 'comment', type: 'string', nullable: true, description: 'Виден только работодателю'),
    new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
])]
#[OA\Schema(schema: 'Application', properties: [
    new OA\Property(property: 'id', type: 'integer', example: 5),
    new OA\Property(property: 'status', type: 'string', enum: ['new', 'viewed', 'shortlisted', 'interview', 'offer', 'hired', 'rejected', 'withdrawn']),
    new OA\Property(property: 'offer', properties: [
        new OA\Property(property: 'id', type: 'string', format: 'uuid'),
        new OA\Property(property: 'title', type: 'string'),
        new OA\Property(property: 'company', type: 'string', nullable: true),
        new OA\Property(property: 'status', type: 'string'),
    ], type: 'object'),
    new OA\Property(property: 'full_name', type: 'string'),
    new OA\Property(property: 'email', type: 'string', format: 'email', nullable: true, description: 'Может не быть у аккаунта через Telegram'),
    new OA\Property(property: 'phone', type: 'string', nullable: true),
    new OA\Property(property: 'cover_letter', type: 'string', nullable: true),
    new OA\Property(property: 'public_status', type: 'string', enum: ['sent', 'viewed', 'invited', 'rejected', 'withdrawn'],
        description: 'Что показывать кандидату: внутренние этапы воронки сюда не попадают'),
    new OA\Property(property: 'conversation_id', type: 'integer', nullable: true, description: 'Ветка чата по этому отклику'),
    new OA\Property(property: 'screening_answers', type: 'object', nullable: true, description: 'Ответы на вопросы отбора, видны работодателю', example: ['a1b2c3' => 'yes']),
    new OA\Property(property: 'expected_salary', type: 'number', nullable: true),
    new OA\Property(property: 'expected_currency', type: 'string', nullable: true),
    new OA\Property(property: 'cv', nullable: true, allOf: [
        new OA\Schema(ref: '#/components/schemas/FileInfo'),
        new OA\Schema(properties: [new OA\Property(property: 'download_url', type: 'string', format: 'uri', nullable: true,
            description: 'Только для работодателя')]),
    ]),
    new OA\Property(property: 'events', type: 'array', items: new OA\Items(ref: '#/components/schemas/ApplicationEvent')),
    new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
    new OA\Property(property: 'updated_at', type: 'string', format: 'date-time'),
])]
#[OA\Schema(schema: 'ApplicationPage', allOf: [
    new OA\Schema(ref: '#/components/schemas/Paginated'),
    new OA\Schema(properties: [new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/Application'))]),
])]
#[OA\Schema(schema: 'OfferFilters', description: 'Те же фильтры, что у GET /offers', properties: [
    new OA\Property(property: 'q', type: 'string'),
    new OA\Property(property: 'category', type: 'string', example: 'banking'),
    new OA\Property(property: 'region', type: 'string'),
    new OA\Property(property: 'city', type: 'string'),
    new OA\Property(property: 'company', type: 'string'),
    new OA\Property(property: 'work_mode', type: 'array', items: new OA\Items(type: 'string'), example: ['remote', 'hybrid']),
    new OA\Property(property: 'experience', type: 'array', items: new OA\Items(type: 'string')),
    new OA\Property(property: 'work_type', type: 'array', items: new OA\Items(type: 'string')),
    new OA\Property(property: 'employment_type', type: 'array', items: new OA\Items(type: 'string')),
    new OA\Property(property: 'skills', type: 'array', items: new OA\Items(type: 'string')),
    new OA\Property(property: 'salary_min', type: 'number'),
    new OA\Property(property: 'currency', type: 'string'),
    new OA\Property(property: 'with_salary', type: 'boolean'),
    new OA\Property(property: 'published_within', type: 'integer'),
])]
#[OA\Schema(schema: 'SavedSearch', properties: [
    new OA\Property(property: 'id', type: 'integer'),
    new OA\Property(property: 'name', type: 'string', nullable: true, example: 'Banking remote'),
    new OA\Property(property: 'filters', ref: '#/components/schemas/OfferFilters'),
    new OA\Property(property: 'frequency', type: 'string', enum: ['instant', 'daily', 'weekly']),
    new OA\Property(property: 'is_active', type: 'boolean'),
    new OA\Property(property: 'last_sent_at', type: 'string', format: 'date-time', nullable: true),
    new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
])]
#[OA\Schema(schema: 'SavedSearchInput', properties: [
    new OA\Property(property: 'name', type: 'string', nullable: true, example: 'Banking remote'),
    new OA\Property(property: 'filters', ref: '#/components/schemas/OfferFilters'),
    new OA\Property(property: 'frequency', type: 'string', enum: ['instant', 'daily', 'weekly'], default: 'daily'),
    new OA\Property(property: 'is_active', type: 'boolean', default: true),
])]
#[OA\Schema(schema: 'Notification', properties: [
    new OA\Property(property: 'id', type: 'string', format: 'uuid'),
    new OA\Property(property: 'type', type: 'string',
        enum: ['application.received', 'application.status_changed', 'offer.moderated', 'saved_search.matches']),
    new OA\Property(property: 'data', type: 'object', example: ['offer_title' => 'Senior Laravel Developer', 'from' => 'viewed', 'to' => 'interview']),
    new OA\Property(property: 'read_at', type: 'string', format: 'date-time', nullable: true),
    new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
])]
class AccountSchemas {}
