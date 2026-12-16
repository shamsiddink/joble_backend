<?php

namespace App\OpenApi\Paths;

use OpenApi\Attributes as OA;

class AuthPaths
{
    #[OA\Post(path: '/auth/register', operationId: 'authRegister', summary: 'Регистрация', tags: ['Auth'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['full_name', 'email', 'password', 'password_confirmation'], properties: [
                new OA\Property(property: 'full_name', type: 'string', example: 'Jasur Aliyev'),
                new OA\Property(property: 'email', type: 'string', format: 'email', example: 'jasur@example.uz'),
                new OA\Property(property: 'password', type: 'string', format: 'password', minLength: 8, example: 'secret123'),
                new OA\Property(property: 'password_confirmation', type: 'string', format: 'password', example: 'secret123'),
                new OA\Property(property: 'phone', type: 'string', example: '+998901234567'),
                new OA\Property(property: 'locale', type: 'string', enum: ['uz', 'ru', 'en']),
                new OA\Property(property: 'device_name', type: 'string', example: 'web'),
            ])),
        responses: [
            new OA\Response(response: 201, description: 'Создан, возвращается токен', content: new OA\JsonContent(ref: '#/components/schemas/AuthToken')),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
            new OA\Response(ref: '#/components/responses/TooManyRequests', response: 429),
        ])]
    public function register() {}

    #[OA\Post(path: '/auth/login', operationId: 'authLogin', summary: 'Вход по email и паролю', tags: ['Auth'],
        description: 'Сотрудникам банков пароль закрыт: 422 с code=use_code — входить по коду (/auth/code/send).',
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['email', 'password'], properties: [
            new OA\Property(property: 'email', type: 'string', format: 'email', example: 'employer@jobflow.uz'),
            new OA\Property(property: 'password', type: 'string', format: 'password', example: 'password'),
            new OA\Property(property: 'device_name', type: 'string', example: 'swagger'),
        ])),
        responses: [
            new OA\Response(response: 200, description: 'Токен', content: new OA\JsonContent(ref: '#/components/schemas/AuthToken')),
            new OA\Response(response: 403, description: 'Аккаунт заблокирован', content: new OA\JsonContent(ref: '#/components/schemas/Error')),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
            new OA\Response(ref: '#/components/responses/TooManyRequests', response: 429),
        ])]
    public function login() {}

    #[OA\Post(path: '/auth/logout', operationId: 'authLogout', summary: 'Выход: отзыв текущего токена', security: [['bearerAuth' => []]], tags: ['Auth'],
        responses: [
            new OA\Response(ref: '#/components/responses/NoContent', response: 204),
            new OA\Response(ref: '#/components/responses/Unauthenticated', response: 401),
        ])]
    public function logout() {}

    #[OA\Get(path: '/auth/me', operationId: 'authMe', summary: 'Текущий пользователь и его компании', security: [['bearerAuth' => []]], tags: ['Auth'],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', ref: '#/components/schemas/User'),
            ])),
            new OA\Response(ref: '#/components/responses/Unauthenticated', response: 401),
        ])]
    public function me() {}

    #[OA\Delete(path: '/me', operationId: 'meDelete', summary: 'Удалить свой аккаунт навсегда', security: [['bearerAuth' => []]], tags: ['Auth'],
        description: 'Удаляются профиль, резюме, CV, отклики с перепиской, избранное, уведомления и токены. Пароль обязателен, если он есть у аккаунта (user.has_password). '
            .'Владелец банка с командой: права переходят администратору банка; если администратора нет — 422. Лимит — 5 попыток за 10 минут.',
        requestBody: new OA\RequestBody(required: false, content: new OA\JsonContent(properties: [
            new OA\Property(property: 'password', type: 'string', format: 'password'),
        ])),
        responses: [
            new OA\Response(ref: '#/components/responses/NoContent', response: 204),
            new OA\Response(ref: '#/components/responses/Unauthenticated', response: 401),
            new OA\Response(response: 422, description: 'Неверный пароль; в команде банка нет администратора; аккаунт администратора площадки', content: new OA\JsonContent(ref: '#/components/schemas/ValidationError')),
            new OA\Response(ref: '#/components/responses/TooManyRequests', response: 429),
        ])]
    public function deleteAccount() {}
}
