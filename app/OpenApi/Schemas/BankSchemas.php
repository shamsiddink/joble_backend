<?php

namespace App\OpenApi\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(schema: 'Bank', description: 'Банк — направление ленты площадки', properties: [
    new OA\Property(property: 'slug', type: 'string', example: 'nbu', description: 'Совпадает с id банка во фронте (src/lib/banks.ts)'),
    new OA\Property(property: 'name', type: 'string', example: 'НБУ', description: 'Короткое имя для ленты'),
    new OA\Property(property: 'full_name', type: 'string', example: 'Национальный банк Узбекистана'),
    new OA\Property(property: 'logo', type: 'string', example: 'nbu.png', description: 'Файл знака в public/banks на фронте'),
    new OA\Property(property: 'logo_url', type: 'string', format: 'uri', nullable: true, description: 'Заполнен, если логотип загружен в API'),
    new OA\Property(property: 'color', type: 'string', example: '#1c4a8f'),
    new OA\Property(property: 'compact', type: 'boolean', description: 'Плотный знак — рисуется мельче'),
    new OA\Property(property: 'placeholder', type: 'boolean', description: 'Временная монограмма вместо логотипа'),
    new OA\Property(property: 'keywords', type: 'array', items: new OA\Items(type: 'string'), example: ['nbu', 'национальныйбанк']),
    new OA\Property(property: 'website', type: 'string', nullable: true),
    new OA\Property(property: 'offers_count', type: 'integer', example: 91),
    new OA\Property(property: 'description', type: 'string', nullable: true, description: 'Поля ниже — только на GET /banks/{bank}'),
    new OA\Property(property: 'license_number', type: 'string', nullable: true),
    new OA\Property(property: 'founded_year', type: 'integer', nullable: true),
    new OA\Property(property: 'employees_range', type: 'string', nullable: true, enum: ['1-100', '101-500', '501-1000', '1001-5000', '5000+']),
    new OA\Property(property: 'hq_city', type: 'string', nullable: true, example: 'tashkent'),
    new OA\Property(property: 'hq_city_name', type: 'string', nullable: true),
    new OA\Property(property: 'socials', type: 'object', nullable: true, example: ['telegram' => 'https://t.me/example']),
    new OA\Property(property: 'companies', type: 'array', description: 'Компании банка, публикующие вакансии', items: new OA\Items(properties: [
        new OA\Property(property: 'slug', type: 'string'),
        new OA\Property(property: 'name', type: 'string'),
        new OA\Property(property: 'is_verified', type: 'boolean'),
    ])),
])]
class BankSchemas {}
