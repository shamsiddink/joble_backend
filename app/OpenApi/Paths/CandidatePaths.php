<?php

namespace App\OpenApi\Paths;

use OpenApi\Attributes as OA;

class CandidatePaths
{
    #[OA\Get(path: '/me/profile', operationId: 'meProfileShow', summary: 'Профиль кандидата', security: [['bearerAuth' => []]], tags: ['Candidate'],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/Profile')])),
            new OA\Response(ref: '#/components/responses/Unauthenticated', response: 401),
        ])]
    public function profile() {}

    #[OA\Put(path: '/me/profile', operationId: 'meProfileUpdate', summary: 'Обновить профиль (частично)', security: [['bearerAuth' => []]], tags: ['Candidate'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/ProfileInput')),
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/Profile')])),
            new OA\Response(ref: '#/components/responses/Unauthenticated', response: 401),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
        ])]
    public function updateProfile() {}

    #[OA\Post(path: '/me/profile/cv', operationId: 'meProfileCv', summary: 'Загрузить резюме', security: [['bearerAuth' => []]], tags: ['Candidate'],
        requestBody: new OA\RequestBody(required: true, content: new OA\MediaType(mediaType: 'multipart/form-data', schema: new OA\Schema(
            required: ['cv'], properties: [new OA\Property(property: 'cv', type: 'string', format: 'binary', description: 'pdf, doc, docx до 5 МБ')]))),
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/Profile')])),
            new OA\Response(ref: '#/components/responses/Unauthenticated', response: 401),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
        ])]
    public function uploadCv() {}

    #[OA\Get(path: '/me/bookmarks', operationId: 'meBookmarks', summary: 'Сохранённые вакансии', security: [['bearerAuth' => []]], tags: ['Candidate'],
        parameters: [new OA\Parameter(ref: '#/components/parameters/Currency'), new OA\Parameter(ref: '#/components/parameters/Page'), new OA\Parameter(ref: '#/components/parameters/PerPage')],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/OfferCardPage')),
            new OA\Response(ref: '#/components/responses/Unauthenticated', response: 401),
        ])]
    public function bookmarks() {}

    #[OA\Put(path: '/me/bookmarks/{offer}', operationId: 'meBookmarkAdd', summary: 'Добавить в закладки (идемпотентно)', security: [['bearerAuth' => []]], tags: ['Candidate'],
        parameters: [new OA\Parameter(ref: '#/components/parameters/OfferId')],
        responses: [
            new OA\Response(ref: '#/components/responses/NoContent', response: 204),
            new OA\Response(ref: '#/components/responses/Unauthenticated', response: 401),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
        ])]
    public function addBookmark() {}

    #[OA\Delete(path: '/me/bookmarks/{offer}', operationId: 'meBookmarkRemove', summary: 'Убрать из закладок', security: [['bearerAuth' => []]], tags: ['Candidate'],
        parameters: [new OA\Parameter(ref: '#/components/parameters/OfferId')],
        responses: [
            new OA\Response(ref: '#/components/responses/NoContent', response: 204),
            new OA\Response(ref: '#/components/responses/Unauthenticated', response: 401),
        ])]
    public function removeBookmark() {}

    #[OA\Get(path: '/me/applications', operationId: 'meApplications', summary: 'Мои отклики', security: [['bearerAuth' => []]], tags: ['Candidate'],
        parameters: [new OA\Parameter(ref: '#/components/parameters/Page'), new OA\Parameter(ref: '#/components/parameters/PerPage')],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/ApplicationPage')),
            new OA\Response(ref: '#/components/responses/Unauthenticated', response: 401),
        ])]
    public function applications() {}

    #[OA\Post(path: '/me/applications/{application}/withdraw', operationId: 'meApplicationWithdraw', summary: 'Отозвать отклик', security: [['bearerAuth' => []]], tags: ['Candidate'],
        parameters: [new OA\Parameter(ref: '#/components/parameters/ApplicationId')],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/Application')])),
            new OA\Response(ref: '#/components/responses/Unauthenticated', response: 401),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
        ])]
    public function withdraw() {}

    #[OA\Get(path: '/me/saved-searches', operationId: 'meSavedSearches', summary: 'Подписки на поиск', security: [['bearerAuth' => []]], tags: ['Candidate'],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/SavedSearch')),
            ])),
            new OA\Response(ref: '#/components/responses/Unauthenticated', response: 401),
        ])]
    public function savedSearches() {}

    #[OA\Post(path: '/me/saved-searches', operationId: 'meSavedSearchCreate', summary: 'Создать подписку (до 20)', security: [['bearerAuth' => []]], tags: ['Candidate'],
        description: 'Новые вакансии по фильтрам приходят уведомлением saved_search.matches (instant — каждые 15 минут, daily, weekly).',
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/SavedSearchInput')),
        responses: [
            new OA\Response(response: 201, description: 'Создано', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/SavedSearch')])),
            new OA\Response(ref: '#/components/responses/Unauthenticated', response: 401),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
        ])]
    public function createSavedSearch() {}

    #[OA\Put(path: '/me/saved-searches/{savedSearch}', operationId: 'meSavedSearchUpdate', summary: 'Изменить подписку', security: [['bearerAuth' => []]], tags: ['Candidate'],
        parameters: [new OA\Parameter(name: 'savedSearch', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/SavedSearchInput')),
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/SavedSearch')])),
            new OA\Response(ref: '#/components/responses/Unauthenticated', response: 401),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
        ])]
    public function updateSavedSearch() {}

    #[OA\Delete(path: '/me/saved-searches/{savedSearch}', operationId: 'meSavedSearchDelete', summary: 'Удалить подписку', security: [['bearerAuth' => []]], tags: ['Candidate'],
        parameters: [new OA\Parameter(name: 'savedSearch', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(ref: '#/components/responses/NoContent', response: 204),
            new OA\Response(ref: '#/components/responses/Unauthenticated', response: 401),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
        ])]
    public function deleteSavedSearch() {}

    #[OA\Get(path: '/me/notifications', operationId: 'meNotifications', summary: 'Уведомления', security: [['bearerAuth' => []]], tags: ['Candidate'],
        parameters: [
            new OA\Parameter(name: 'unread', in: 'query', description: 'Только непрочитанные', schema: new OA\Schema(type: 'boolean')),
            new OA\Parameter(ref: '#/components/parameters/Page'),
            new OA\Parameter(ref: '#/components/parameters/PerPage'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(allOf: [
                new OA\Schema(ref: '#/components/schemas/Paginated'),
                new OA\Schema(properties: [
                    new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/Notification')),
                    new OA\Property(property: 'meta', properties: [new OA\Property(property: 'unread_count', type: 'integer')], type: 'object'),
                ]),
            ])),
            new OA\Response(ref: '#/components/responses/Unauthenticated', response: 401),
        ])]
    public function notifications() {}

    #[OA\Post(path: '/me/notifications/{notification}/read', operationId: 'meNotificationRead', summary: 'Отметить прочитанным', security: [['bearerAuth' => []]], tags: ['Candidate'],
        parameters: [new OA\Parameter(name: 'notification', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))],
        responses: [
            new OA\Response(ref: '#/components/responses/NoContent', response: 204),
            new OA\Response(ref: '#/components/responses/Unauthenticated', response: 401),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
        ])]
    public function readNotification() {}

    #[OA\Post(path: '/me/notifications/read-all', operationId: 'meNotificationsReadAll', summary: 'Отметить все прочитанными', security: [['bearerAuth' => []]], tags: ['Candidate'],
        responses: [
            new OA\Response(ref: '#/components/responses/NoContent', response: 204),
            new OA\Response(ref: '#/components/responses/Unauthenticated', response: 401),
        ])]
    public function readAll() {}
}
