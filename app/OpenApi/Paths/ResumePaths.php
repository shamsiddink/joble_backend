<?php

namespace App\OpenApi\Paths;

use OpenApi\Attributes as OA;

class ResumePaths
{
    #[OA\Get(path: '/me/resumes', operationId: 'meResumes', summary: 'Мои резюме', security: [['bearerAuth' => []]], tags: ['Resumes'],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/ResumeCard')),
            ])),
            new OA\Response(ref: '#/components/responses/Unauthenticated', response: 401),
        ])]
    public function index() {}

    #[OA\Post(path: '/me/resumes', operationId: 'meResumeCreate', summary: 'Создать резюме (до 10)', security: [['bearerAuth' => []]], tags: ['Resumes'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/ResumeInput')),
        responses: [
            new OA\Response(response: 201, description: 'Создано', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/Resume')])),
            new OA\Response(ref: '#/components/responses/Unauthenticated', response: 401),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
        ])]
    public function store() {}

    #[OA\Get(path: '/me/resumes/{resume}', operationId: 'meResumeShow', summary: 'Резюме целиком', security: [['bearerAuth' => []]], tags: ['Resumes'],
        parameters: [new OA\Parameter(name: 'resume', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/Resume')])),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
        ])]
    public function show() {}

    #[OA\Put(path: '/me/resumes/{resume}', operationId: 'meResumeUpdate', summary: 'Изменить резюме', security: [['bearerAuth' => []]], tags: ['Resumes'],
        description: 'Переданные блоки experiences / educations / languages / skills заменяют текущие целиком.',
        parameters: [new OA\Parameter(name: 'resume', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/ResumeInput')),
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/Resume')])),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
        ])]
    public function update() {}

    #[OA\Delete(path: '/me/resumes/{resume}', operationId: 'meResumeDelete', summary: 'Удалить резюме', security: [['bearerAuth' => []]], tags: ['Resumes'],
        parameters: [new OA\Parameter(name: 'resume', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))],
        responses: [new OA\Response(ref: '#/components/responses/NoContent', response: 204)])]
    public function destroy() {}

    #[OA\Post(path: '/me/resumes/{resume}/publish', operationId: 'meResumePublish', summary: 'Опубликовать резюме', security: [['bearerAuth' => []]], tags: ['Resumes'],
        description: 'Нужен хотя бы один блок опыта или заполненное «о себе».',
        parameters: [new OA\Parameter(name: 'resume', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/Resume')])),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
        ])]
    public function publish() {}

    #[OA\Post(path: '/me/resumes/{resume}/hide', operationId: 'meResumeHide', summary: 'Снять резюме с публикации', security: [['bearerAuth' => []]], tags: ['Resumes'],
        parameters: [new OA\Parameter(name: 'resume', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))],
        responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/Resume')]))])]
    public function hide() {}

    #[OA\Post(path: '/me/resumes/{resume}/files', operationId: 'meResumeFiles', summary: 'Загрузить файл резюме или фото', security: [['bearerAuth' => []]], tags: ['Resumes'],
        parameters: [new OA\Parameter(name: 'resume', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\MediaType(mediaType: 'multipart/form-data', schema: new OA\Schema(properties: [
            new OA\Property(property: 'cv', type: 'string', format: 'binary', description: 'pdf, doc, docx до 5 МБ'),
            new OA\Property(property: 'photo', type: 'string', format: 'binary', description: 'png, jpg, webp до 1 МБ'),
        ]))),
        responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/Resume')]))])]
    public function files() {}

    #[OA\Get(path: '/resumes/{resume}', operationId: 'resumeShow', summary: 'Публичное резюме', tags: ['Resumes'],
        description: 'Доступно, если резюме опубликовано и его видимость public или link.',
        parameters: [new OA\Parameter(name: 'resume', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/Resume')])),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
        ])]
    public function publicShow() {}

    #[OA\Get(path: '/employer/resumes', operationId: 'employerResumes', summary: 'База резюме', security: [['bearerAuth' => []]], tags: ['Employer: resumes'],
        description: 'Опубликованные резюме с видимостью public или employers. Только сотрудникам подтверждённого банка — как и резюме с контактами, отклики и переписка работодателя.',
        parameters: [
            new OA\Parameter(name: 'q', in: 'query', schema: new OA\Schema(type: 'string'), example: 'laravel'),
            new OA\Parameter(name: 'category', in: 'query', schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'city', in: 'query', schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'experience', in: 'query', schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'work_mode', in: 'query', schema: new OA\Schema(type: 'string', enum: ['office', 'hybrid', 'remote'])),
            new OA\Parameter(ref: '#/components/parameters/Page'),
            new OA\Parameter(ref: '#/components/parameters/PerPage'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(allOf: [
                new OA\Schema(ref: '#/components/schemas/Paginated'),
                new OA\Schema(properties: [new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/ResumeCard'))]),
            ])),
            new OA\Response(ref: '#/components/responses/Unauthenticated', response: 401),
            new OA\Response(ref: '#/components/responses/BankRequired', response: 403),
        ])]
    public function employerIndex() {}

    #[OA\Get(path: '/employer/resumes/{resume}', operationId: 'employerResumeShow', summary: 'Резюме кандидата с контактами', security: [['bearerAuth' => []]], tags: ['Employer: resumes'],
        parameters: [new OA\Parameter(name: 'resume', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/Resume')])),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
        ])]
    public function employerShow() {}
}
