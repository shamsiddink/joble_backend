<?php

namespace App\OpenApi\Paths;

use OpenApi\Attributes as OA;

/** Импорт резюме в конструктор CV. */
class CvImportPaths
{
    #[OA\Post(path: '/me/cvs/import', operationId: 'meCvImport', summary: 'Черновик CV из файла или текста резюме',
        security: [['bearerAuth' => []]], tags: ['Candidate'],
        description: 'Принимает PDF, DOCX или TXT до 5 МБ (поле file) либо вставленный текст (поле text). '
            .'Понимает выгрузку hh.uz / hh.ru и обычные резюме на русском, узбекском и английском. '
            .'Ничего не сохраняет: возвращает черновик в формате тела POST /me/cvs, список того, чего не нашли (notes: missing:<поле>), '
            .'и счётчики найденного (found: «ключ:число»). Сканы без текстового слоя не читаются — ответ 422. Лимит — 20 запросов в минуту.',
        requestBody: new OA\RequestBody(required: true, content: new OA\MediaType(mediaType: 'multipart/form-data', schema: new OA\Schema(properties: [
            new OA\Property(property: 'file', type: 'string', format: 'binary', description: 'pdf, docx, txt до 5 МБ'),
            new OA\Property(property: 'text', type: 'string', maxLength: 60000, description: 'Текст резюме, если файла нет'),
        ]))),
        responses: [
            new OA\Response(response: 200, description: 'Черновик CV', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', properties: [
                    new OA\Property(property: 'cv', type: 'object', description: 'Поля как в теле POST /me/cvs: title, template, personal, summary, experiences, education, skills, languages, certifications, projects',
                        example: ['title' => 'Кредитный аналитик', 'personal' => ['full_name' => 'Алиев Тимур', 'headline' => 'Кредитный аналитик', 'email' => 'timur@mail.ru', 'phone' => '+998 90 123 45 67', 'city' => 'Ташкент'],
                            'experiences' => [['company' => 'АКБ «Kapitalbank»', 'position' => 'Старший кредитный аналитик', 'city' => 'Ташкент', 'start' => '2021-06', 'end' => null, 'current' => true, 'description' => '…']],
                            'languages' => [['name' => 'Русский', 'level' => 'C2']], 'skills' => [['name' => 'Excel']]]),
                    new OA\Property(property: 'notes', type: 'array', items: new OA\Items(type: 'string'), example: ['missing:education']),
                    new OA\Property(property: 'found', type: 'array', items: new OA\Items(type: 'string'), example: ['experience:2', 'education:0', 'skills:6', 'languages:3']),
                    new OA\Property(property: 'chars', type: 'integer', example: 1307),
                ], type: 'object'),
            ])),
            new OA\Response(ref: '#/components/responses/Unauthenticated', response: 401),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
        ])]
    public function import() {}
}
