<?php

namespace App\OpenApi\Paths;

use OpenApi\Attributes as OA;

/**
 * Разделы админки :8080 (AdminRegistry) для /admin на сайте: справочники, данные и полное редактирование.
 * resource: banks, categories, skills, cities, plans, resumes, applications, subscriptions, tenants, companies, offers, users.
 * Подключение банков (приглашения, команды, заявки, проверка, домены) — на своих адресах.
 */
class AdminResourcePaths
{
    private const AUTH = [['bearerAuth' => []]];

    #[OA\Get(path: '/admin/resources', operationId: 'adminResources', summary: 'Разделы админки', security: self::AUTH, tags: ['Admin'],
        description: 'Для меню: key, title, group (core | directory | data), can_create.',
        responses: [
            new OA\Response(response: 200, description: 'OK'),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
        ])]
    public function index() {}

    #[OA\Get(path: '/admin/resources/{resource}/schema', operationId: 'adminResourceSchema', summary: 'Описание раздела', security: self::AUTH, tags: ['Admin'],
        description: 'Колонки, поля формы (type: text, textarea, number, color, select, relation, boolean, list, translations, datetime, file; options для select и relation; required — с учётом обязательных колонок базы), фильтры с вариантами, действия, права (can_create, can_edit, can_delete).',
        parameters: [new OA\Parameter(name: 'resource', in: 'path', required: true, schema: new OA\Schema(type: 'string', example: 'categories'))],
        responses: [
            new OA\Response(response: 200, description: 'OK'),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
        ])]
    public function schema() {}

    #[OA\Get(path: '/admin/resources/{resource}', operationId: 'adminResourceList', summary: 'Список записей раздела', security: self::AUTH, tags: ['Admin'],
        description: 'Поиск по колонкам раздела (переводимые названия — по всем языкам). Фильтры — параметрами с ключами из schema.filters. Ячейки — данные: type text | status (text, tone) | bool | date | image (url, bank_key) | empty; href — ссылка на страницу сайта.',
        parameters: [
            new OA\Parameter(name: 'resource', in: 'path', required: true, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'q', in: 'query', schema: new OA\Schema(type: 'string')),
            new OA\Parameter(ref: '#/components/parameters/Page'),
            new OA\Parameter(ref: '#/components/parameters/PerPage'),
        ],
        responses: [new OA\Response(response: 200, description: 'OK, data: [{id, label, cells}], meta: {total, current_page, last_page}')])]
    public function list() {}

    #[OA\Post(path: '/admin/resources/{resource}', operationId: 'adminResourceStore', summary: 'Создать запись', security: self::AUTH, tags: ['Admin'],
        description: 'multipart/form-data, как форма :8080: переводы — name_uz, name_ru, name_en; список — через запятую; флажок — 1 (неотмеченный не присылают); дата — по Ташкенту, YYYY-MM-DDTHH:mm; файл логотипа — PNG, JPG, WEBP или SVG.',
        parameters: [new OA\Parameter(name: 'resource', in: 'path', required: true, schema: new OA\Schema(type: 'string'))],
        responses: [
            new OA\Response(response: 201, description: 'Создано: data {id, label, values, files, status}'),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
        ])]
    public function store() {}

    #[OA\Get(path: '/admin/resources/{resource}/{id}', operationId: 'adminResourceShow', summary: 'Запись для формы', security: self::AUTH, tags: ['Admin'],
        description: 'values — значения полей в том виде, в каком их отправляет форма; files — ссылки на загруженные логотипы.',
        parameters: [
            new OA\Parameter(name: 'resource', in: 'path', required: true, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK'),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
        ])]
    public function show() {}

    #[OA\Post(path: '/admin/resources/{resource}/{id}', operationId: 'adminResourceUpdate', summary: 'Сохранить запись', security: self::AUTH, tags: ['Admin'],
        description: 'POST, а не PUT: PHP не разбирает multipart в PUT. Формат — как при создании. Себе нельзя снять права администратора или заблокировать себя (422); блокировка пользователя закрывает все его сессии.',
        parameters: [
            new OA\Parameter(name: 'resource', in: 'path', required: true, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK'),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
        ])]
    public function update() {}

    #[OA\Delete(path: '/admin/resources/{resource}/{id}', operationId: 'adminResourceDestroy', summary: 'Удалить запись', security: self::AUTH, tags: ['Admin'],
        description: 'Если на запись ссылаются другие данные — 422 с советом сделать её неактивной.',
        parameters: [
            new OA\Parameter(name: 'resource', in: 'path', required: true, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(ref: '#/components/responses/NoContent', response: 204),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
        ])]
    public function destroy() {}

    #[OA\Post(path: '/admin/resources/{resource}/{id}/actions/{action}', operationId: 'adminResourceAction', summary: 'Действие над записью', security: self::AUTH, tags: ['Admin'],
        description: 'Вакансии: approve, reject, pause, close (публикуются только вакансии подтверждённого банка). Компании: verify, block.',
        parameters: [
            new OA\Parameter(name: 'resource', in: 'path', required: true, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'action', in: 'path', required: true, schema: new OA\Schema(type: 'string')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK'),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
        ])]
    public function action() {}
}
