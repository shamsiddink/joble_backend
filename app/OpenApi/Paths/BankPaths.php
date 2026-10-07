<?php

namespace App\OpenApi\Paths;

use OpenApi\Attributes as OA;

class BankPaths
{
    #[OA\Get(path: '/banks', operationId: 'banks', summary: 'Лента банков со счётчиками вакансий', tags: ['Banks'],
        responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [
            new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/Bank')),
            new OA\Property(property: 'meta', properties: [new OA\Property(property: 'total_offers', type: 'integer', example: 2832)], type: 'object'),
        ]))])]
    public function index() {}

    #[OA\Get(path: '/banks/{bank}', operationId: 'bankShow', summary: 'Профиль банка', tags: ['Banks'],
        parameters: [new OA\Parameter(name: 'bank', in: 'path', required: true, schema: new OA\Schema(type: 'string'), example: 'nbu')],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', ref: '#/components/schemas/Bank'),
            ])),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
        ])]
    public function show() {}

    #[OA\Get(path: '/banks/{bank}/logo', operationId: 'bankLogo', summary: 'Логотип банка (файл)', tags: ['Banks'],
        description: 'Отдаётся, если логотип загружен в API; иначе фронт берёт файл из public/banks по полю logo.',
        parameters: [new OA\Parameter(name: 'bank', in: 'path', required: true, schema: new OA\Schema(type: 'string'))],
        responses: [
            new OA\Response(response: 200, description: 'Изображение', content: new OA\MediaType(mediaType: 'image/*', schema: new OA\Schema(type: 'string', format: 'binary'))),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
        ])]
    public function logo() {}
}
