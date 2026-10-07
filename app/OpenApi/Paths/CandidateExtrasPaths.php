<?php

namespace App\OpenApi\Paths;

use OpenApi\Attributes as OA;

/** Эндпоинты из поставки фронтенда: CV, анонимный режим, истории собеседований, индекс прозрачности. */
class CandidateExtrasPaths
{
    #[OA\Post(path: '/auth/forgot-password', operationId: 'forgotPassword', summary: 'Письмо со ссылкой на смену пароля', tags: ['Auth'],
        description: 'Ответ одинаковый для существующей и несуществующей почты. Ссылка ведёт на /reset-password фронтенда (JOBFLOW_SITE_URL).',
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['email'], properties: [
            new OA\Property(property: 'email', type: 'string', format: 'email'),
        ])),
        responses: [new OA\Response(response: 200, description: 'OK')])]
    public function forgotPassword() {}

    #[OA\Post(path: '/auth/reset-password', operationId: 'resetPassword', summary: 'Смена пароля по токену из письма', tags: ['Auth'],
        description: 'После смены все токены Sanctum пользователя отзываются.',
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['token', 'email', 'password', 'password_confirmation'], properties: [
            new OA\Property(property: 'token', type: 'string'),
            new OA\Property(property: 'email', type: 'string', format: 'email'),
            new OA\Property(property: 'password', type: 'string', format: 'password'),
            new OA\Property(property: 'password_confirmation', type: 'string', format: 'password'),
        ])),
        responses: [
            new OA\Response(response: 200, description: 'Пароль изменён'),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
        ])]
    public function resetPassword() {}

    #[OA\Get(path: '/me/privacy', operationId: 'mePrivacy', summary: 'Анонимный режим кандидата', security: [['bearerAuth' => []]], tags: ['Candidate'],
        responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [
            new OA\Property(property: 'data', ref: '#/components/schemas/Privacy'),
        ]))])]
    public function privacy() {}

    #[OA\Put(path: '/me/privacy', operationId: 'mePrivacyUpdate', summary: 'Изменить анонимный режим', security: [['bearerAuth' => []]], tags: ['Candidate'],
        description: 'hidden_banks — slug компаний, которым не показывать резюме кандидата в базе работодателя.',
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/Privacy')),
        responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [
            new OA\Property(property: 'data', ref: '#/components/schemas/Privacy'),
        ]))])]
    public function privacyUpdate() {}

    #[OA\Post(path: '/me/applications/{application}/reveal', operationId: 'applicationReveal', summary: 'Открыть контакты по анонимному отклику',
        security: [['bearerAuth' => []]], tags: ['Candidate'],
        description: 'До вызова работодатель видит опыт и ответы, но не имя, контакты и файл CV.',
        parameters: [new OA\Parameter(name: 'application', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [
            new OA\Property(property: 'data', ref: '#/components/schemas/Application'),
        ]))])]
    public function reveal() {}

    #[OA\Get(path: '/companies/{company}/interviews', operationId: 'companyInterviews', summary: 'Истории собеседований компании', tags: ['Companies'],
        description: 'Отдаются только прошедшие модерацию.',
        parameters: [new OA\Parameter(name: 'company', in: 'path', required: true, schema: new OA\Schema(type: 'string'), example: 'turonbank')],
        responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [
            new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/InterviewStory')),
        ]))])]
    public function interviews() {}

    #[OA\Post(path: '/companies/{company}/interviews', operationId: 'companyInterviewStore', summary: 'Прислать историю собеседования',
        security: [['bearerAuth' => []]], tags: ['Companies'],
        description: 'Создаётся со статусом pending, публикуется после модерации в админке.',
        parameters: [new OA\Parameter(name: 'company', in: 'path', required: true, schema: new OA\Schema(type: 'string'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/InterviewStory')),
        responses: [new OA\Response(response: 201, description: 'Принято на модерацию')])]
    public function interviewStore() {}

    #[OA\Get(path: '/stats/banks', operationId: 'statsBanks', summary: 'Индекс прозрачности: скорость и доля ответов', tags: ['Banks'],
        description: 'Считается по истории статусов откликов: медиана времени до первого ответа и доля отвеченных.',
        responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [
            new OA\Property(property: 'data', type: 'array', items: new OA\Items(properties: [
                new OA\Property(property: 'company_slug', type: 'string', example: 'turonbank'),
                new OA\Property(property: 'applications', type: 'integer', example: 128),
                new OA\Property(property: 'median_response_hours', type: 'number', nullable: true, example: 5),
                new OA\Property(property: 'response_rate', type: 'number', example: 0.82),
            ])),
        ]))])]
    public function statsBanks() {}
}
