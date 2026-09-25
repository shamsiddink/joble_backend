<?php

namespace App\OpenApi\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(schema: 'ResumeCard', description: 'Короткая карточка резюме', properties: [
    new OA\Property(property: 'id', type: 'string', format: 'uuid'),
    new OA\Property(property: 'title', type: 'string', example: 'Backend developer (PHP, Python)'),
    new OA\Property(property: 'category', type: 'string', nullable: true, example: 'php'),
    new OA\Property(property: 'experience_level', type: 'string', nullable: true),
    new OA\Property(property: 'experience_months', type: 'integer', nullable: true, example: 42),
    new OA\Property(property: 'city', type: 'string', nullable: true),
    new OA\Property(property: 'salary_expectation', type: 'number', nullable: true, example: 2200),
    new OA\Property(property: 'salary_currency', type: 'string', nullable: true, example: 'USD'),
    new OA\Property(property: 'skills', type: 'array', items: new OA\Items(type: 'string')),
    new OA\Property(property: 'status', type: 'string', enum: ['draft', 'published', 'hidden']),
    new OA\Property(property: 'visibility', type: 'string', enum: ['public', 'employers', 'link']),
    new OA\Property(property: 'views_count', type: 'integer'),
    new OA\Property(property: 'published_at', type: 'string', format: 'date-time', nullable: true),
    new OA\Property(property: 'updated_at', type: 'string', format: 'date-time'),
])]
#[OA\Schema(schema: 'Resume', description: 'Полное резюме: карточка плюс блоки', allOf: [
    new OA\Schema(ref: '#/components/schemas/ResumeCard'),
    new OA\Schema(properties: [
    new OA\Property(property: 'about', type: 'string', nullable: true),
    new OA\Property(property: 'relocation', type: 'boolean'),
    new OA\Property(property: 'travel_ready', type: 'string', enum: ['never', 'sometimes', 'often']),
    new OA\Property(property: 'employment_types', type: 'array', items: new OA\Items(type: 'string'), example: ['permanent', 'b2b']),
    new OA\Property(property: 'work_modes', type: 'array', items: new OA\Items(type: 'string'), example: ['remote', 'hybrid']),
    new OA\Property(property: 'city_name', type: 'string', nullable: true),
    new OA\Property(property: 'contacts', type: 'object', nullable: true, description: 'Видны владельцу и работодателю'),
    new OA\Property(property: 'owner', nullable: true, properties: [
        new OA\Property(property: 'full_name', type: 'string'),
        new OA\Property(property: 'email', type: 'string'),
    ], type: 'object'),
    new OA\Property(property: 'experiences', type: 'array', items: new OA\Items(properties: [
        new OA\Property(property: 'company', type: 'string'),
        new OA\Property(property: 'position', type: 'string'),
        new OA\Property(property: 'city', type: 'string', nullable: true),
        new OA\Property(property: 'website', type: 'string', nullable: true),
        new OA\Property(property: 'started_on', type: 'string', format: 'date'),
        new OA\Property(property: 'finished_on', type: 'string', format: 'date', nullable: true),
        new OA\Property(property: 'is_current', type: 'boolean'),
        new OA\Property(property: 'description', type: 'string', nullable: true),
    ])),
    new OA\Property(property: 'educations', type: 'array', items: new OA\Items(properties: [
        new OA\Property(property: 'kind', type: 'string', enum: ['education', 'course', 'certificate']),
        new OA\Property(property: 'institution', type: 'string'),
        new OA\Property(property: 'faculty', type: 'string', nullable: true),
        new OA\Property(property: 'degree', type: 'string', nullable: true),
        new OA\Property(property: 'finished_year', type: 'integer', nullable: true),
    ])),
    new OA\Property(property: 'languages', type: 'array', items: new OA\Items(properties: [
        new OA\Property(property: 'code', type: 'string', example: 'en'),
        new OA\Property(property: 'level', type: 'string', enum: ['A1', 'A2', 'B1', 'B2', 'C1', 'C2', 'native']),
    ])),
    new OA\Property(property: 'skills', type: 'array', items: new OA\Items(ref: '#/components/schemas/Skill')),
    new OA\Property(property: 'cv', ref: '#/components/schemas/FileInfo', nullable: true),
    ]),
])]
#[OA\Schema(schema: 'ResumeInput', description: 'POST — обязателен title; PUT — любые поля частично', required: ['title'], properties: [
    new OA\Property(property: 'title', type: 'string', maxLength: 150, example: 'Backend developer (PHP, Python)'),
    new OA\Property(property: 'category', type: 'string', nullable: true, example: 'php'),
    new OA\Property(property: 'experience_level', type: 'string', enum: ['intern', 'junior', 'mid', 'senior', 'lead', 'manager']),
    new OA\Property(property: 'city', type: 'string', nullable: true, example: 'tashkent'),
    new OA\Property(property: 'relocation', type: 'boolean'),
    new OA\Property(property: 'travel_ready', type: 'string', enum: ['never', 'sometimes', 'often']),
    new OA\Property(property: 'employment_types', type: 'array', items: new OA\Items(type: 'string'), example: ['permanent']),
    new OA\Property(property: 'work_modes', type: 'array', items: new OA\Items(type: 'string'), example: ['remote']),
    new OA\Property(property: 'salary_expectation', type: 'number', nullable: true, example: 2200),
    new OA\Property(property: 'salary_currency', type: 'string', enum: ['UZS', 'USD', 'EUR']),
    new OA\Property(property: 'about', type: 'string', nullable: true),
    new OA\Property(property: 'contacts', type: 'object', example: ['telegram' => '@jamshid']),
    new OA\Property(property: 'visibility', type: 'string', enum: ['public', 'employers', 'link']),
    new OA\Property(property: 'experiences', type: 'array', description: 'Полностью заменяет блок опыта',
        items: new OA\Items(required: ['company', 'position', 'started_on'], properties: [
            new OA\Property(property: 'company', type: 'string', example: 'Registan Labs'),
            new OA\Property(property: 'position', type: 'string', example: 'Backend developer'),
            new OA\Property(property: 'city', type: 'string'),
            new OA\Property(property: 'website', type: 'string', format: 'uri'),
            new OA\Property(property: 'started_on', type: 'string', format: 'date', example: '2022-03-01'),
            new OA\Property(property: 'finished_on', type: 'string', format: 'date', nullable: true, description: 'NULL — работает сейчас'),
            new OA\Property(property: 'description', type: 'string'),
        ])),
    new OA\Property(property: 'educations', type: 'array', items: new OA\Items(required: ['institution'], properties: [
        new OA\Property(property: 'kind', type: 'string', enum: ['education', 'course', 'certificate'], default: 'education'),
        new OA\Property(property: 'institution', type: 'string', example: 'TATU'),
        new OA\Property(property: 'faculty', type: 'string'),
        new OA\Property(property: 'degree', type: 'string', enum: ['secondary', 'vocational', 'bachelor', 'master', 'phd']),
        new OA\Property(property: 'finished_year', type: 'integer', example: 2020),
    ])),
    new OA\Property(property: 'languages', type: 'array', items: new OA\Items(required: ['code', 'level'], properties: [
        new OA\Property(property: 'code', type: 'string', example: 'en'),
        new OA\Property(property: 'level', type: 'string', enum: ['A1', 'A2', 'B1', 'B2', 'C1', 'C2', 'native']),
    ])),
    new OA\Property(property: 'skills', type: 'array', items: new OA\Items(required: ['slug'], properties: [
        new OA\Property(property: 'slug', type: 'string', example: 'laravel'),
        new OA\Property(property: 'level', type: 'integer', minimum: 1, maximum: 5),
    ])),
])]
#[OA\Schema(schema: 'Tenant', description: 'Рабочее пространство работодателя', properties: [
    new OA\Property(property: 'id', type: 'integer'),
    new OA\Property(property: 'slug', type: 'string', example: 'amudarya-group', description: 'Поддомен и значение заголовка X-Tenant'),
    new OA\Property(property: 'name', type: 'string', example: 'Amudarya Group'),
    new OA\Property(property: 'status', type: 'string', enum: ['active', 'suspended']),
    new OA\Property(property: 'settings', type: 'object', example: ['locale' => 'ru']),
    new OA\Property(property: 'role', type: 'string', enum: ['owner', 'admin', 'recruiter']),
    new OA\Property(property: 'companies_count', type: 'integer'),
    new OA\Property(property: 'offers_count', type: 'integer'),
    new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
])]
class ResumeSchemas {}
