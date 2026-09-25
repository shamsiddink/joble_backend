<?php

namespace App\OpenApi\Schemas;

use OpenApi\Attributes as OA;

#[OA\Parameter(parameter: 'Page', name: 'page', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, default: 1))]
#[OA\Parameter(parameter: 'PerPage', name: 'per_page', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 50, default: 20))]
#[OA\Parameter(parameter: 'Currency', name: 'currency', in: 'query', description: 'Валюта для пересчёта зарплат в ответе',
    schema: new OA\Schema(type: 'string', enum: ['UZS', 'USD', 'EUR'], default: 'UZS'))]
#[OA\Parameter(parameter: 'AcceptLanguage', name: 'Accept-Language', in: 'header', description: 'Язык названий справочников',
    schema: new OA\Schema(type: 'string', enum: ['uz', 'ru', 'en'], default: 'en'))]
#[OA\Parameter(parameter: 'TenantHeader', name: 'X-Tenant', in: 'header', description: 'Рабочее пространство: slug или id. Без заголовка берётся первое доступное',
    schema: new OA\Schema(type: 'string'), example: 'amudarya-group')]
#[OA\Parameter(parameter: 'OfferId', name: 'offer', in: 'path', required: true, description: 'public_id вакансии (UUID)',
    schema: new OA\Schema(type: 'string', format: 'uuid'))]
#[OA\Parameter(parameter: 'CompanyId', name: 'company', in: 'path', required: true, description: 'ID компании',
    schema: new OA\Schema(type: 'integer'))]
#[OA\Parameter(parameter: 'ApplicationId', name: 'application', in: 'path', required: true, description: 'ID отклика',
    schema: new OA\Schema(type: 'integer'))]
class CommonParameters {}
