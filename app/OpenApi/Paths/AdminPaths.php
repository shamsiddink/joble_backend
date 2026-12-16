<?php

namespace App\OpenApi\Paths;

use OpenApi\Attributes as OA;

class AdminPaths
{
    #[OA\Get(path: '/admin/offers', operationId: 'adminOffers', summary: 'Очередь модерации', security: [['bearerAuth' => []]], tags: ['Admin'],
        parameters: [
            new OA\Parameter(name: 'status', in: 'query', schema: new OA\Schema(type: 'string', default: 'moderation',
                enum: ['draft', 'moderation', 'published', 'paused', 'closed', 'expired', 'rejected'])),
            new OA\Parameter(ref: '#/components/parameters/Page'),
            new OA\Parameter(ref: '#/components/parameters/PerPage'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/OfferCardPage')),
            new OA\Response(ref: '#/components/responses/Unauthenticated', response: 401),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
        ])]
    public function offers() {}

    #[OA\Post(path: '/admin/offers/{offer}/approve', operationId: 'adminOfferApprove', summary: 'Одобрить и опубликовать', security: [['bearerAuth' => []]], tags: ['Admin'],
        description: 'published_at = сейчас, expires_at = +JOBFLOW_OFFER_TTL_DAYS (30). Автор получает уведомление offer.moderated.',
        parameters: [new OA\Parameter(ref: '#/components/parameters/OfferId')],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/Offer')])),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/Conflict', response: 409),
        ])]
    public function approve() {}

    #[OA\Post(path: '/admin/offers/{offer}/reject', operationId: 'adminOfferReject', summary: 'Отклонить с причиной', security: [['bearerAuth' => []]], tags: ['Admin'],
        parameters: [new OA\Parameter(ref: '#/components/parameters/OfferId')],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['reason'], properties: [
            new OA\Property(property: 'reason', type: 'string', maxLength: 500, example: 'Укажите вилку зарплаты'),
        ])),
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/Offer')])),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/Conflict', response: 409),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
        ])]
    public function reject() {}

    #[OA\Post(path: '/admin/companies/{company}/verify', operationId: 'adminCompanyVerify', summary: 'Подтвердить компанию', security: [['bearerAuth' => []]], tags: ['Admin'],
        parameters: [new OA\Parameter(ref: '#/components/parameters/CompanyId')],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/Company')])),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
        ])]
    public function verify() {}

    #[OA\Post(path: '/admin/companies/{company}/block', operationId: 'adminCompanyBlock', summary: 'Заблокировать компанию', security: [['bearerAuth' => []]], tags: ['Admin'],
        description: 'Все опубликованные, приостановленные и ожидающие модерации вакансии компании закрываются.',
        parameters: [new OA\Parameter(ref: '#/components/parameters/CompanyId')],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/Company')])),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
        ])]
    public function block() {}

    #[OA\Get(path: '/admin/audit-log', operationId: 'adminAuditLog', summary: 'Журнал действий', security: [['bearerAuth' => []]], tags: ['Admin'],
        parameters: [
            new OA\Parameter(name: 'entity_type', in: 'query', schema: new OA\Schema(type: 'string', enum: ['offer', 'company', 'user', 'offer_report', 'company_verification', 'company_invitation', 'company_member', 'verified_email_domain'])),
            new OA\Parameter(name: 'entity_id', in: 'query', schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'actor_id', in: 'query', schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(ref: '#/components/parameters/Page'),
            new OA\Parameter(ref: '#/components/parameters/PerPage'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(allOf: [
                new OA\Schema(ref: '#/components/schemas/Paginated'),
                new OA\Schema(properties: [new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/AuditLogEntry'))]),
            ])),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
        ])]
    public function auditLog() {}
}
