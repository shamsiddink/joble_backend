<?php

namespace App\OpenApi\Paths;

use OpenApi\Attributes as OA;

class TenantPaths
{
    #[OA\Get(path: '/me/tenants', operationId: 'meTenants', summary: 'Мои рабочие пространства', security: [['bearerAuth' => []]], tags: ['Workspaces'],
        responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [
            new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/Tenant')),
        ]))])]
    public function index() {}

    #[OA\Post(path: '/me/tenants', operationId: 'meTenantCreate', summary: 'Создать рабочее пространство', security: [['bearerAuth' => []]], tags: ['Workspaces'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['name'], properties: [
            new OA\Property(property: 'name', type: 'string', example: 'Amudarya Group'),
            new OA\Property(property: 'slug', type: 'string', description: 'Поддомен; по умолчанию из названия'),
            new OA\Property(property: 'settings', type: 'object', example: ['locale' => 'ru']),
        ])),
        responses: [
            new OA\Response(response: 201, description: 'Создано', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/Tenant')])),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
        ])]
    public function store() {}

    #[OA\Get(path: '/employer/tenant', operationId: 'employerTenant', summary: 'Текущее пространство', security: [['bearerAuth' => []]], tags: ['Workspaces'],
        description: 'Пространство выбирается заголовком X-Tenant (slug или id) либо поддоменом; без него берётся первое доступное.',
        parameters: [new OA\Parameter(ref: '#/components/parameters/TenantHeader')],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/Tenant')])),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
        ])]
    public function current() {}

    #[OA\Put(path: '/employer/tenant', operationId: 'employerTenantUpdate', summary: 'Изменить пространство (owner/admin)', security: [['bearerAuth' => []]], tags: ['Workspaces'],
        parameters: [new OA\Parameter(ref: '#/components/parameters/TenantHeader')],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(properties: [
            new OA\Property(property: 'name', type: 'string'),
            new OA\Property(property: 'slug', type: 'string'),
            new OA\Property(property: 'settings', type: 'object'),
        ])),
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/Tenant')])),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
        ])]
    public function update() {}

    #[OA\Get(path: '/employer/tenant/members', operationId: 'employerTenantMembers', summary: 'Участники пространства', security: [['bearerAuth' => []]], tags: ['Workspaces'],
        parameters: [new OA\Parameter(ref: '#/components/parameters/TenantHeader')],
        responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [
            new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/Member')),
        ]))])]
    public function members() {}

    #[OA\Post(path: '/employer/tenant/members', operationId: 'employerTenantMemberAdd', summary: 'Добавить участника', security: [['bearerAuth' => []]], tags: ['Workspaces'],
        parameters: [new OA\Parameter(ref: '#/components/parameters/TenantHeader')],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['email', 'role'], properties: [
            new OA\Property(property: 'email', type: 'string', format: 'email'),
            new OA\Property(property: 'role', type: 'string', enum: ['admin', 'recruiter']),
        ])),
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/Member')),
            ])),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
        ])]
    public function addMember() {}

    #[OA\Delete(path: '/employer/tenant/members/{user}', operationId: 'employerTenantMemberRemove', summary: 'Удалить участника', security: [['bearerAuth' => []]], tags: ['Workspaces'],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/TenantHeader'),
            new OA\Parameter(name: 'user', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [new OA\Response(ref: '#/components/responses/NoContent', response: 204)])]
    public function removeMember() {}
}
