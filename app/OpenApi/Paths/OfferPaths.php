<?php

namespace App\OpenApi\Paths;

use OpenApi\Attributes as OA;

class OfferPaths
{
    #[OA\Get(path: '/offers', operationId: 'offersIndex', summary: 'Лента вакансий с фильтрами и сортировкой', tags: ['Offers'],
        description: 'Только опубликованные. С токеном в карточках появляется is_bookmarked.',
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/FilterQ'),
            new OA\Parameter(name: 'paginate', in: 'query', description: 'cursor — выдача по курсору (meta.next_cursor), без COUNT и без перебора страниц; по умолчанию постраничная',
                schema: new OA\Schema(type: 'string', enum: ['page', 'cursor'])),
            new OA\Parameter(ref: '#/components/parameters/FilterBank'),
            new OA\Parameter(ref: '#/components/parameters/FilterCategory'),
            new OA\Parameter(ref: '#/components/parameters/FilterRegion'),
            new OA\Parameter(ref: '#/components/parameters/FilterCity'),
            new OA\Parameter(ref: '#/components/parameters/FilterCompany'),
            new OA\Parameter(ref: '#/components/parameters/FilterWorkMode'),
            new OA\Parameter(ref: '#/components/parameters/FilterExperience'),
            new OA\Parameter(ref: '#/components/parameters/FilterWorkType'),
            new OA\Parameter(ref: '#/components/parameters/FilterEmploymentType'),
            new OA\Parameter(ref: '#/components/parameters/FilterSkills'),
            new OA\Parameter(ref: '#/components/parameters/FilterSalaryMin'),
            new OA\Parameter(ref: '#/components/parameters/FilterWithSalary'),
            new OA\Parameter(ref: '#/components/parameters/FilterPublishedWithin'),
            new OA\Parameter(ref: '#/components/parameters/FilterSort'),
            new OA\Parameter(ref: '#/components/parameters/Currency'),
            new OA\Parameter(ref: '#/components/parameters/Page'),
            new OA\Parameter(ref: '#/components/parameters/PerPage'),
            new OA\Parameter(ref: '#/components/parameters/AcceptLanguage'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Страница ленты', content: new OA\JsonContent(allOf: [
                new OA\Schema(ref: '#/components/schemas/OfferCardPage'),
                new OA\Schema(properties: [new OA\Property(property: 'meta', properties: [
                    new OA\Property(property: 'currency', type: 'string', example: 'UZS'),
                ], type: 'object')]),
            ])),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
        ])]
    public function index() {}

    #[OA\Get(path: '/offers/facets', operationId: 'offersFacets', summary: 'Счётчики для панели фильтров', tags: ['Offers'],
        description: 'Принимает те же фильтры, что и /offers. Кэшируется на 60 секунд.',
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/FilterQ'),
            new OA\Parameter(name: 'paginate', in: 'query', description: 'cursor — выдача по курсору (meta.next_cursor), без COUNT и без перебора страниц; по умолчанию постраничная',
                schema: new OA\Schema(type: 'string', enum: ['page', 'cursor'])),
            new OA\Parameter(ref: '#/components/parameters/FilterBank'),
            new OA\Parameter(ref: '#/components/parameters/FilterCategory'),
            new OA\Parameter(ref: '#/components/parameters/FilterRegion'),
            new OA\Parameter(ref: '#/components/parameters/FilterCity'),
            new OA\Parameter(ref: '#/components/parameters/FilterWorkMode'),
            new OA\Parameter(ref: '#/components/parameters/FilterExperience'),
            new OA\Parameter(ref: '#/components/parameters/FilterWorkType'),
            new OA\Parameter(ref: '#/components/parameters/FilterEmploymentType'),
            new OA\Parameter(ref: '#/components/parameters/FilterSkills'),
            new OA\Parameter(ref: '#/components/parameters/FilterSalaryMin'),
            new OA\Parameter(ref: '#/components/parameters/FilterWithSalary'),
            new OA\Parameter(ref: '#/components/parameters/FilterPublishedWithin'),
            new OA\Parameter(ref: '#/components/parameters/Currency'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', ref: '#/components/schemas/Facets'),
            ])),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
        ])]
    public function facets() {}

    #[OA\Get(path: '/offers/map', operationId: 'offersMap', summary: 'Точки для карты Узбекистана', tags: ['Offers'],
        description: 'С zoom < 12 — кластеры по сетке (~60 px), иначе отдельные вакансии (до 2000). Фильтры — как у /offers.',
        parameters: [
            new OA\Parameter(name: 'bbox', in: 'query', description: 'Видимая область: west,south,east,north',
                schema: new OA\Schema(type: 'string'), example: '69.1,41.2,69.4,41.4'),
            new OA\Parameter(name: 'zoom', in: 'query', description: 'Масштаб карты 0–22. Без него всегда отдаются отдельные вакансии, без кластеров',
                schema: new OA\Schema(type: 'integer', minimum: 0, maximum: 22), example: 6),
            new OA\Parameter(name: 'fields', in: 'query', description: 'minimal — только id, банк и координаты (ответ втрое меньше); подробности берите из GET /offers/{offer}',
                schema: new OA\Schema(type: 'string', enum: ['full', 'minimal'])),
            new OA\Parameter(name: 'limit', in: 'query', description: 'Сколько точек вернуть (50–2000, по умолчанию 2000)',
                schema: new OA\Schema(type: 'integer', minimum: 50, maximum: 2000, default: 2000)),
            new OA\Parameter(ref: '#/components/parameters/FilterQ'),
            new OA\Parameter(name: 'paginate', in: 'query', description: 'cursor — выдача по курсору (meta.next_cursor), без COUNT и без перебора страниц; по умолчанию постраничная',
                schema: new OA\Schema(type: 'string', enum: ['page', 'cursor'])),
            new OA\Parameter(ref: '#/components/parameters/FilterBank'),
            new OA\Parameter(ref: '#/components/parameters/FilterCategory'),
            new OA\Parameter(ref: '#/components/parameters/FilterRegion'),
            new OA\Parameter(ref: '#/components/parameters/FilterWorkMode'),
            new OA\Parameter(ref: '#/components/parameters/FilterExperience'),
            new OA\Parameter(ref: '#/components/parameters/FilterEmploymentType'),
            new OA\Parameter(ref: '#/components/parameters/FilterSalaryMin'),
            new OA\Parameter(ref: '#/components/parameters/FilterWithSalary'),
            new OA\Parameter(ref: '#/components/parameters/Currency'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', type: 'array', items: new OA\Items(oneOf: [
                    new OA\Schema(ref: '#/components/schemas/MapCluster'),
                    new OA\Schema(ref: '#/components/schemas/MapOffer'),
                ])),
                new OA\Property(property: 'meta', properties: [
                    new OA\Property(property: 'mode', type: 'string', enum: ['clusters', 'offers']),
                    new OA\Property(property: 'count', type: 'integer'),
                    new OA\Property(property: 'limit', type: 'integer'),
                    new OA\Property(property: 'truncated', type: 'boolean', description: 'Точек больше, чем limit — нужно приблизить карту'),
                ], type: 'object'),
            ])),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
        ])]
    public function map() {}

    #[OA\Get(path: '/offers/{offer}', operationId: 'offersShow', summary: 'Вакансия целиком', tags: ['Offers'],
        description: 'Только опубликованные. Просмотр засчитывается в статистику.',
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/OfferId'),
            new OA\Parameter(ref: '#/components/parameters/Currency'),
            new OA\Parameter(ref: '#/components/parameters/AcceptLanguage'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', ref: '#/components/schemas/Offer'),
            ])),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
        ])]
    public function show() {}

    #[OA\Post(path: '/offers/{offer}/apply', operationId: 'offersApply', summary: 'Откликнуться на вакансию', tags: ['Offers'],
        description: "Гость: full_name, email и cv обязательны.\nС токеном: имя и email берутся из аккаунта, cv — из профиля, если не загружен новый.\nЛимит — 30 откликов в час.",
        security: [[], ['bearerAuth' => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\MediaType(mediaType: 'multipart/form-data', schema: new OA\Schema(properties: [
            new OA\Property(property: 'full_name', type: 'string', example: 'Jamshid Rahimov'),
            new OA\Property(property: 'email', type: 'string', format: 'email', example: 'jamshid@example.uz'),
            new OA\Property(property: 'phone', type: 'string', example: '+998901234567'),
            new OA\Property(property: 'cover_letter', type: 'string'),
            new OA\Property(property: 'expected_salary', type: 'number', example: 2500),
            new OA\Property(property: 'expected_currency', type: 'string', enum: ['UZS', 'USD', 'EUR']),
            new OA\Property(property: 'resume_id', type: 'string', format: 'uuid', description: 'Откликнуться готовым резюме вместо файла'),
            new OA\Property(property: 'gostaff_cv_id', type: 'string', format: 'uuid', description: 'Откликнуться версией CV GoStaff: к отклику приложится её снимок'),
            new OA\Property(property: 'anonymous', type: 'boolean', description: 'Скрыть имя и контакты до согласия кандидата'),
            new OA\Property(property: 'screening_answers', type: 'string', description: 'JSON-объект {«id вопроса»: «ответ»}', example: '{"a1b2c3":"yes"}'),
            new OA\Property(property: 'cv', type: 'string', format: 'binary', description: 'pdf, doc, docx до 5 МБ'),
        ]))),
        parameters: [new OA\Parameter(ref: '#/components/parameters/OfferId')],
        responses: [
            new OA\Response(response: 201, description: 'Отклик создан', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', ref: '#/components/schemas/Application'),
            ])),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
            new OA\Response(response: 422, description: 'Ошибка валидации, повторный отклик или вакансия принимает отклики на внешнем сайте',
                content: new OA\JsonContent(ref: '#/components/schemas/ValidationError')),
            new OA\Response(ref: '#/components/responses/TooManyRequests', response: 429),
        ])]
    public function apply() {}
}
