<?php

namespace App\OpenApi\Paths;

use OpenApi\Attributes as OA;

/** Переписка по отклику и уведомления браузера. */
class ChatPaths
{
    #[OA\Get(path: '/me/conversations', operationId: 'meConversations', summary: 'Переписки кандидата', security: [['bearerAuth' => []]], tags: ['Chat'],
        description: 'Ветка заводится вместе с откликом. У работодателя тот же список по адресу /employer/conversations.',
        responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(allOf: [
            new OA\Schema(ref: '#/components/schemas/Paginated'),
            new OA\Schema(properties: [new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/Conversation'))]),
        ]))])]
    public function index() {}

    #[OA\Get(path: '/me/conversations/unread', operationId: 'meConversationsUnread', summary: 'Счётчик непрочитанного', security: [['bearerAuth' => []]], tags: ['Chat'],
        responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [
            new OA\Property(property: 'data', properties: [
                new OA\Property(property: 'conversations', type: 'integer', example: 2),
                new OA\Property(property: 'messages', type: 'integer', example: 5),
            ], type: 'object'),
        ]))])]
    public function unread() {}

    #[OA\Get(path: '/me/conversations/{conversation}/messages', operationId: 'meConversationMessages', summary: 'Сообщения ветки',
        security: [['bearerAuth' => []]], tags: ['Chat'],
        description: 'Открытие ветки обнуляет её счётчик непрочитанного. Системные сообщения (author=system) — история статусов отклика.',
        parameters: [new OA\Parameter(name: 'conversation', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [
            new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/ChatMessage')),
            new OA\Property(property: 'meta', properties: [new OA\Property(property: 'conversation', ref: '#/components/schemas/Conversation')], type: 'object'),
        ]))])]
    public function messages() {}

    #[OA\Post(path: '/me/conversations/{conversation}/messages', operationId: 'meConversationSend', summary: 'Отправить сообщение',
        security: [['bearerAuth' => []]], tags: ['Chat'],
        parameters: [new OA\Parameter(name: 'conversation', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['body'], properties: [
            new OA\Property(property: 'body', type: 'string', maxLength: 4000),
        ])),
        responses: [new OA\Response(response: 201, description: 'Отправлено', content: new OA\JsonContent(properties: [
            new OA\Property(property: 'data', ref: '#/components/schemas/ChatMessage'),
        ]))])]
    public function store() {}

    #[OA\Get(path: '/push-key', operationId: 'pushKey', summary: 'Публичный ключ VAPID для подписки браузера', tags: ['Chat'],
        responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [
            new OA\Property(property: 'data', properties: [new OA\Property(property: 'public_key', type: 'string', nullable: true)], type: 'object'),
        ]))])]
    public function pushKey() {}

    #[OA\Post(path: '/me/push-subscriptions', operationId: 'pushSubscribe', summary: 'Подписать браузер на уведомления',
        security: [['bearerAuth' => []]], tags: ['Chat'],
        description: 'Тело — результат PushManager.subscribe(). Пуш приходит без содержимого, свежие уведомления сервис-воркер забирает из /me/notifications.',
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['endpoint'], properties: [
            new OA\Property(property: 'endpoint', type: 'string', format: 'uri'),
            new OA\Property(property: 'keys', properties: [
                new OA\Property(property: 'p256dh', type: 'string'),
                new OA\Property(property: 'auth', type: 'string'),
            ], type: 'object'),
        ])),
        responses: [new OA\Response(response: 201, description: 'Подписка сохранена')])]
    public function subscribe() {}

    #[OA\Delete(path: '/me/push-subscriptions', operationId: 'pushUnsubscribe', summary: 'Отписать браузер', security: [['bearerAuth' => []]], tags: ['Chat'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['endpoint'], properties: [
            new OA\Property(property: 'endpoint', type: 'string'),
        ])),
        responses: [new OA\Response(ref: '#/components/responses/NoContent', response: 204)])]
    public function unsubscribe() {}
}
