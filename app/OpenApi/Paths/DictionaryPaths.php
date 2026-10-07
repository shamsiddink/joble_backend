<?php

namespace App\OpenApi\Paths;

use OpenApi\Attributes as OA;

class DictionaryPaths
{
    #[OA\Get(path: '/categories', operationId: 'categories', summary: 'Лента категорий со счётчиками вакансий', tags: ['Dictionaries'],
        parameters: [new OA\Parameter(ref: '#/components/parameters/AcceptLanguage')],
        responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [
            new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/Category')),
            new OA\Property(property: 'meta', properties: [new OA\Property(property: 'total_offers', type: 'integer', example: 2823)], type: 'object'),
        ]))])]
    public function categories() {}

    #[OA\Get(path: '/regions', operationId: 'regions', summary: '14 регионов с городами и счётчиками', tags: ['Dictionaries'],
        parameters: [new OA\Parameter(ref: '#/components/parameters/AcceptLanguage')],
        responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [
            new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/Region')),
        ]))])]
    public function regions() {}

    #[OA\Get(path: '/skills', operationId: 'skills', summary: 'Навыки (автодополнение)', tags: ['Dictionaries'],
        parameters: [
            new OA\Parameter(name: 'q', in: 'query', description: 'Подстрока названия', schema: new OA\Schema(type: 'string', maxLength: 50), example: 'lar'),
            new OA\Parameter(name: 'category', in: 'query', description: 'slug категории', schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'limit', in: 'query', description: 'По умолчанию 20 при q, иначе 200', schema: new OA\Schema(type: 'integer', maximum: 200)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/Skill')),
            ])),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
        ])]
    public function skills() {}

    #[OA\Get(path: '/dictionaries', operationId: 'dictionaries', summary: 'Значения фильтров, типы договоров, валюты и курсы', tags: ['Dictionaries'],
        parameters: [new OA\Parameter(ref: '#/components/parameters/AcceptLanguage')],
        responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [
            new OA\Property(property: 'data', ref: '#/components/schemas/Dictionaries'),
        ]))])]
    public function dictionaries() {}

    #[OA\Get(path: '/plans', operationId: 'plans', summary: 'Тарифы размещения', tags: ['Dictionaries'],
        responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [
            new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/PricingPlan')),
        ]))])]
    public function plans() {}

    #[OA\Get(path: '/companies', operationId: 'companies', summary: 'Каталог компаний', tags: ['Companies'],
        description: 'Сортировка — по числу открытых вакансий. logo_url заполнен, если компания загрузила логотип; иначе используйте знак банка из блока bank.',
        parameters: [
            new OA\Parameter(name: 'q', in: 'query', description: 'Поиск по названию', schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'bank', in: 'query', description: 'slug банка', schema: new OA\Schema(type: 'string'), example: 'nbu'),
            new OA\Parameter(name: 'with_offers', in: 'query', description: 'Только с открытыми вакансиями', schema: new OA\Schema(type: 'boolean')),
            new OA\Parameter(ref: '#/components/parameters/Page'),
            new OA\Parameter(ref: '#/components/parameters/PerPage'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(allOf: [
                new OA\Schema(ref: '#/components/schemas/Paginated'),
                new OA\Schema(properties: [new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/Company'))]),
            ])),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
        ])]
    public function companies() {}

    #[OA\Get(path: '/companies/{company}', operationId: 'companyShow', summary: 'Публичная страница компании', tags: ['Companies'],
        parameters: [new OA\Parameter(name: 'company', in: 'path', required: true, description: 'slug компании',
            schema: new OA\Schema(type: 'string'), example: 'amudarya-tech')],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', ref: '#/components/schemas/Company'),
            ])),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
        ])]
    public function company() {}

    #[OA\Get(path: '/companies/{company}/logo', operationId: 'companyLogo', summary: 'Логотип компании (файл)', tags: ['Companies'],
        parameters: [new OA\Parameter(name: 'company', in: 'path', required: true, description: 'slug компании', schema: new OA\Schema(type: 'string'))],
        responses: [
            new OA\Response(response: 200, description: 'Изображение', content: new OA\MediaType(mediaType: 'image/*',
                schema: new OA\Schema(type: 'string', format: 'binary'))),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
        ])]
    public function logo() {}
}
