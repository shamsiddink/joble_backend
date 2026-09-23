<?php

namespace App\OpenApi\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(schema: 'Category', properties: [
    new OA\Property(property: 'slug', type: 'string', example: 'banking'),
    new OA\Property(property: 'name', type: 'string', example: 'Banking'),
    new OA\Property(property: 'icon', type: 'string', description: 'Имя иконки lucide', example: 'landmark'),
    new OA\Property(property: 'color_from', type: 'string', nullable: true, example: '#0d7c66'),
    new OA\Property(property: 'color_to', type: 'string', nullable: true, example: '#41b3a2'),
    new OA\Property(property: 'is_new', type: 'boolean', example: true),
    new OA\Property(property: 'offers_count', type: 'integer', example: 111),
])]
#[OA\Schema(schema: 'City', properties: [
    new OA\Property(property: 'slug', type: 'string', example: 'samarkand'),
    new OA\Property(property: 'name', type: 'string', example: 'Самарканд'),
    new OA\Property(property: 'lat', type: 'number', format: 'float', example: 39.6542),
    new OA\Property(property: 'lng', type: 'number', format: 'float', example: 66.9597),
    new OA\Property(property: 'is_popular', type: 'boolean'),
])]
#[OA\Schema(schema: 'Region', properties: [
    new OA\Property(property: 'code', type: 'string', example: 'UZ-SA'),
    new OA\Property(property: 'name', type: 'string', example: 'Самаркандская область'),
    new OA\Property(property: 'lat', type: 'number', format: 'float'),
    new OA\Property(property: 'lng', type: 'number', format: 'float'),
    new OA\Property(property: 'offers_count', type: 'integer', example: 236),
    new OA\Property(property: 'cities', type: 'array', items: new OA\Items(ref: '#/components/schemas/City')),
])]
#[OA\Schema(schema: 'Skill', properties: [
    new OA\Property(property: 'slug', type: 'string', example: 'laravel'),
    new OA\Property(property: 'name', type: 'string', example: 'Laravel'),
    new OA\Property(property: 'level', type: 'integer', minimum: 1, maximum: 5, description: 'Есть у навыков вакансии и профиля'),
    new OA\Property(property: 'is_required', type: 'boolean', description: 'Только у навыков вакансии'),
])]
#[OA\Schema(schema: 'Dictionaries', properties: [
    new OA\Property(property: 'experience_levels', type: 'array', items: new OA\Items(type: 'string'), example: ['intern', 'junior', 'mid', 'senior', 'lead', 'manager']),
    new OA\Property(property: 'work_modes', type: 'array', items: new OA\Items(type: 'string'), example: ['office', 'hybrid', 'remote']),
    new OA\Property(property: 'work_types', type: 'array', items: new OA\Items(type: 'string'), example: ['full_time', 'part_time', 'practice', 'freelance']),
    new OA\Property(property: 'salary_periods', type: 'array', items: new OA\Items(type: 'string'), example: ['hour', 'day', 'month', 'year']),
    new OA\Property(property: 'sort_options', type: 'array', items: new OA\Items(type: 'string'), example: ['default', 'latest', 'salary_desc', 'salary_asc']),
    new OA\Property(property: 'published_within', type: 'array', items: new OA\Items(type: 'integer'), example: [1, 3, 7, 14, 30]),
    new OA\Property(property: 'employment_types', type: 'array', items: new OA\Items(properties: [
        new OA\Property(property: 'code', type: 'string', example: 'b2b'),
        new OA\Property(property: 'name', type: 'string', example: 'B2B'),
    ])),
    new OA\Property(property: 'currencies', type: 'array', items: new OA\Items(properties: [
        new OA\Property(property: 'code', type: 'string', example: 'USD'),
        new OA\Property(property: 'symbol', type: 'string', example: '$'),
        new OA\Property(property: 'rate_to_uzs', type: 'number', example: 12055.33),
    ])),
    new OA\Property(property: 'rates_date', type: 'string', format: 'date', nullable: true),
])]
#[OA\Schema(schema: 'PricingPlan', properties: [
    new OA\Property(property: 'code', type: 'string', example: 'pro'),
    new OA\Property(property: 'name', type: 'string', example: 'Pro'),
    new OA\Property(property: 'price_uzs', type: 'integer', example: 990000),
    new OA\Property(property: 'duration_days', type: 'integer', example: 30),
    new OA\Property(property: 'features', type: 'object', example: ['featured_days' => 7]),
])]
class DictionarySchemas {}
