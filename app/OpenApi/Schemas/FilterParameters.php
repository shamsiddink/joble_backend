<?php

namespace App\OpenApi\Schemas;

use OpenApi\Attributes as OA;

/**
 * Параметры фильтрации ленты — общие для /offers, /offers/facets, /offers/map.
 * Массивы можно передавать как work_mode[]=remote&work_mode[]=hybrid или work_mode=remote,hybrid.
 */
#[OA\Parameter(parameter: 'FilterQ', name: 'q', in: 'query', description: 'Поиск по названию, компании, навыкам и описанию (префиксный: «pyth» найдёт Python)',
    schema: new OA\Schema(type: 'string', maxLength: 100), example: 'laravel')]
#[OA\Parameter(parameter: 'FilterBank', name: 'bank[]', in: 'query', description: 'Банки (slug из GET /banks); можно несколько или через запятую',
    schema: new OA\Schema(type: 'array', maxItems: 10, items: new OA\Items(type: 'string')), explode: true, example: ['nbu'])]
#[OA\Parameter(parameter: 'FilterCategory', name: 'category', in: 'query', description: 'slug категории (GET /categories)',
    schema: new OA\Schema(type: 'string'), example: 'banking')]
#[OA\Parameter(parameter: 'FilterRegion', name: 'region', in: 'query', description: 'Код региона ISO 3166-2 (GET /regions)',
    schema: new OA\Schema(type: 'string'), example: 'UZ-TK')]
#[OA\Parameter(parameter: 'FilterCity', name: 'city', in: 'query', description: 'slug города',
    schema: new OA\Schema(type: 'string'), example: 'tashkent')]
#[OA\Parameter(parameter: 'FilterCompany', name: 'company', in: 'query', description: 'slug компании',
    schema: new OA\Schema(type: 'string'))]
#[OA\Parameter(parameter: 'FilterWorkMode', name: 'work_mode[]', in: 'query', description: 'Формат работы',
    schema: new OA\Schema(type: 'array', items: new OA\Items(type: 'string', enum: ['office', 'hybrid', 'remote'])), explode: true)]
#[OA\Parameter(parameter: 'FilterExperience', name: 'experience[]', in: 'query', description: 'Уровень',
    schema: new OA\Schema(type: 'array', items: new OA\Items(type: 'string', enum: ['intern', 'junior', 'mid', 'senior', 'lead', 'manager'])), explode: true)]
#[OA\Parameter(parameter: 'FilterWorkType', name: 'work_type[]', in: 'query', description: 'Тип работы',
    schema: new OA\Schema(type: 'array', items: new OA\Items(type: 'string', enum: ['full_time', 'part_time', 'practice', 'freelance'])), explode: true)]
#[OA\Parameter(parameter: 'FilterEmploymentType', name: 'employment_type[]', in: 'query', description: 'Тип договора (коды из /dictionaries)',
    schema: new OA\Schema(type: 'array', items: new OA\Items(type: 'string', enum: ['permanent', 'b2b', 'contract', 'internship'])), explode: true)]
#[OA\Parameter(parameter: 'FilterSkills', name: 'skills[]', in: 'query', description: 'slug навыков, до 5 — вакансия должна содержать все',
    schema: new OA\Schema(type: 'array', maxItems: 5, items: new OA\Items(type: 'string')), explode: true)]
#[OA\Parameter(parameter: 'FilterSalaryMin', name: 'salary_min', in: 'query', description: 'Минимальная зарплата в месяц (в валюте из currency)',
    schema: new OA\Schema(type: 'number', minimum: 0), example: 1500)]
#[OA\Parameter(parameter: 'FilterWithSalary', name: 'with_salary', in: 'query', description: 'Только с указанной зарплатой',
    schema: new OA\Schema(type: 'boolean'))]
#[OA\Parameter(parameter: 'FilterPublishedWithin', name: 'published_within', in: 'query', description: 'Опубликованы за последние N дней',
    schema: new OA\Schema(type: 'integer', enum: [1, 3, 7, 14, 30]))]
#[OA\Parameter(parameter: 'FilterSort', name: 'sort', in: 'query',
    description: 'default — выделенные сверху, при поиске по релевантности, затем свежие; latest; salary_desc; salary_asc',
    schema: new OA\Schema(type: 'string', enum: ['default', 'latest', 'salary_desc', 'salary_asc'], default: 'default'))]
class FilterParameters {}
