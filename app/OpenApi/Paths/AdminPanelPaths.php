<?php

namespace App\OpenApi\Paths;

use OpenApi\Attributes as OA;

/**
 * Админ-панель сайта (/admin на фронтенде): сводка, банки, вакансии, пользователи, жалобы, проверка банков.
 * Все адреса — только для пользователя с is_admin.
 */
class AdminPanelPaths
{
    private const AUTH = [['bearerAuth' => []]];

    #[OA\Get(path: '/admin/stats', operationId: 'adminStats', summary: 'Сводка для «Обзора»', security: self::AUTH, tags: ['Admin'],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/AdminStats')])),
            new OA\Response(ref: '#/components/responses/Unauthenticated', response: 401),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
        ])]
    public function stats() {}

    // ---------- Банки ----------

    #[OA\Get(path: '/admin/companies', operationId: 'adminCompanies', summary: 'Список компаний', security: self::AUTH, tags: ['Admin'],
        description: 'Поиск по названию, slug, юр. названию, ИНН и почте HR. Сначала новые.',
        parameters: [
            new OA\Parameter(name: 'q', in: 'query', schema: new OA\Schema(type: 'string', maxLength: 100)),
            new OA\Parameter(name: 'status', in: 'query', schema: new OA\Schema(type: 'string', enum: ['pending', 'active', 'blocked'])),
            new OA\Parameter(name: 'verified', in: 'query', schema: new OA\Schema(type: 'string', enum: ['yes', 'no'])),
            new OA\Parameter(ref: '#/components/parameters/Page'),
            new OA\Parameter(ref: '#/components/parameters/PerPage'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(allOf: [
                new OA\Schema(ref: '#/components/schemas/Paginated'),
                new OA\Schema(properties: [new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/AdminCompany'))]),
            ])),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
        ])]
    public function companies() {}

    #[OA\Get(path: '/admin/companies/{company}', operationId: 'adminCompanyShow', summary: 'Карточка банка', security: self::AUTH, tags: ['Admin'],
        description: 'Профиль, команда, последние вакансии, число приглашений и заявки на проверку.',
        parameters: [new OA\Parameter(ref: '#/components/parameters/CompanyId')],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/AdminCompanyDetail')),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
        ])]
    public function company() {}

    #[OA\Post(path: '/admin/companies/{company}/unblock', operationId: 'adminCompanyUnblock', summary: 'Снять блокировку с компании', security: self::AUTH, tags: ['Admin'],
        description: 'Подтверждённый банк снова активен, неподтверждённый возвращается в «ждёт проверки». Закрытые при блокировке вакансии не возвращаются.',
        parameters: [new OA\Parameter(ref: '#/components/parameters/CompanyId')],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/AdminCompany')])),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/Conflict', response: 409),
        ])]
    public function unblockCompany() {}

    // ---------- Вакансии ----------

    #[OA\Get(path: '/admin/offers/{offer}', operationId: 'adminOfferShow', summary: 'Вакансия в любом статусе', security: self::AUTH, tags: ['Admin'],
        description: 'Полная вакансия для проверки перед решением + автор, статус банка и открытые жалобы.',
        parameters: [new OA\Parameter(ref: '#/components/parameters/OfferId')],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/AdminOfferDetail')),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
        ])]
    public function offer() {}

    // ---------- Пользователи ----------

    #[OA\Get(path: '/admin/users', operationId: 'adminUsers', summary: 'Пользователи', security: self::AUTH, tags: ['Admin'],
        parameters: [
            new OA\Parameter(name: 'q', in: 'query', description: 'Имя, почта или телефон', schema: new OA\Schema(type: 'string', maxLength: 100)),
            new OA\Parameter(name: 'filter', in: 'query', schema: new OA\Schema(type: 'string', default: 'all', enum: ['all', 'employer', 'admin', 'blocked'])),
            new OA\Parameter(ref: '#/components/parameters/Page'),
            new OA\Parameter(ref: '#/components/parameters/PerPage'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/AdminUser')),
                new OA\Property(property: 'meta', ref: '#/components/schemas/PageMeta'),
            ])),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
        ])]
    public function users() {}

    #[OA\Post(path: '/admin/users/{user}/block', operationId: 'adminUserBlock', summary: 'Заблокировать пользователя', security: self::AUTH, tags: ['Admin'],
        description: 'Вход закрывается, все токены отзываются сразу. Себя и администратора заблокировать нельзя (422).',
        parameters: [new OA\Parameter(name: 'user', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(required: false, content: new OA\JsonContent(properties: [
            new OA\Property(property: 'reason', type: 'string', nullable: true, maxLength: 500, description: 'Пишется в журнал действий'),
        ])),
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/AdminUser')])),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
        ])]
    public function blockUser() {}

    #[OA\Post(path: '/admin/users/{user}/unblock', operationId: 'adminUserUnblock', summary: 'Разблокировать пользователя', security: self::AUTH, tags: ['Admin'],
        parameters: [new OA\Parameter(name: 'user', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/AdminUser')])),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
        ])]
    public function unblockUser() {}

    // ---------- Жалобы ----------

    #[OA\Post(path: '/offers/{offer}/report', operationId: 'offerReport', summary: 'Пожаловаться на вакансию', security: self::AUTH, tags: ['Offers'],
        description: 'Одна открытая жалоба от человека на вакансию. После JOBFLOW_REPORTS_AUTO_MODERATION (3) жалоб от разных людей вакансия снимается с показа и уходит на модерацию. Лимит — 10 жалоб в час.',
        parameters: [new OA\Parameter(ref: '#/components/parameters/OfferId')],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['reason'], properties: [
            new OA\Property(property: 'reason', type: 'string', enum: ['fake', 'asks_money', 'personal_data', 'spam', 'other']),
            new OA\Property(property: 'comment', type: 'string', nullable: true, maxLength: 1000, description: 'Обязателен при reason=other'),
        ])),
        responses: [
            new OA\Response(response: 201, description: 'Жалоба принята', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', properties: [
                    new OA\Property(property: 'id', type: 'integer'),
                    new OA\Property(property: 'status', type: 'string', example: 'open'),
                ], type: 'object'),
            ])),
            new OA\Response(ref: '#/components/responses/Unauthenticated', response: 401),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
            new OA\Response(ref: '#/components/responses/TooManyRequests', response: 429),
        ])]
    public function report() {}

    #[OA\Get(path: '/admin/reports', operationId: 'adminReports', summary: 'Жалобы на вакансии', security: self::AUTH, tags: ['Admin'],
        description: 'Открытые — сначала старые, разобранные — сначала свежие.',
        parameters: [
            new OA\Parameter(name: 'status', in: 'query', schema: new OA\Schema(type: 'string', default: 'open', enum: ['open', 'dismissed', 'actioned', 'all'])),
            new OA\Parameter(ref: '#/components/parameters/Page'),
            new OA\Parameter(ref: '#/components/parameters/PerPage'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/OfferReport')),
                new OA\Property(property: 'meta', ref: '#/components/schemas/PageMeta'),
            ])),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
        ])]
    public function reports() {}

    #[OA\Post(path: '/admin/reports/{report}/resolve', operationId: 'adminReportResolve', summary: 'Решение по жалобе', security: self::AUTH, tags: ['Admin'],
        description: 'dismiss — жалоба не подтвердилась. close_offer — вакансия закрывается, все открытые жалобы на неё получают статус actioned.',
        parameters: [new OA\Parameter(name: 'report', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['action'], properties: [
            new OA\Property(property: 'action', type: 'string', enum: ['dismiss', 'close_offer']),
            new OA\Property(property: 'note', type: 'string', nullable: true, maxLength: 1000),
        ])),
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', properties: [
                    new OA\Property(property: 'id', type: 'integer'),
                    new OA\Property(property: 'status', type: 'string', enum: ['dismissed', 'actioned']),
                ], type: 'object'),
            ])),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/Conflict', response: 409),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
        ])]
    public function resolveReport() {}

    // ---------- Проверка банков ----------

    #[OA\Get(path: '/admin/company-verifications', operationId: 'adminVerifications', summary: 'Заявки на проверку банков', security: self::AUTH, tags: ['Admin'],
        parameters: [
            new OA\Parameter(name: 'status', in: 'query', schema: new OA\Schema(type: 'string', default: 'pending_review', enum: ['pending_review', 'pending_code', 'approved', 'rejected', 'all'])),
            new OA\Parameter(ref: '#/components/parameters/Page'),
            new OA\Parameter(ref: '#/components/parameters/PerPage'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/AdminVerification')),
                new OA\Property(property: 'meta', ref: '#/components/schemas/PageMeta'),
            ])),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
        ])]
    public function verifications() {}

    #[OA\Post(path: '/admin/company-verifications/{verification}/approve', operationId: 'adminVerificationApprove', summary: 'Подтвердить банк по заявке', security: self::AUTH, tags: ['Admin'],
        description: 'Банк становится проверенным, остальные открытые заявки банка закрываются.',
        parameters: [new OA\Parameter(name: 'verification', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(required: false, content: new OA\JsonContent(properties: [
            new OA\Property(property: 'note', type: 'string', nullable: true, maxLength: 1000),
        ])),
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/CompanyVerificationRequest')])),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
        ])]
    public function approveVerification() {}

    #[OA\Post(path: '/admin/company-verifications/{verification}/reject', operationId: 'adminVerificationReject', summary: 'Отклонить заявку', security: self::AUTH, tags: ['Admin'],
        description: 'Причина обязательна — её видит банк в кабинете.',
        parameters: [new OA\Parameter(name: 'verification', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['note'], properties: [
            new OA\Property(property: 'note', type: 'string', maxLength: 1000, example: 'Нужна доверенность с печатью банка'),
        ])),
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/CompanyVerificationRequest')])),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
        ])]
    public function rejectVerification() {}

    #[OA\Get(path: '/admin/company-verifications/{verification}/document', operationId: 'adminVerificationDocument', summary: 'Документ из заявки', tags: ['Admin'],
        description: 'Только по подписанной ссылке document_url из списка заявок (живёт 30 минут). Без подписи — 403.',
        parameters: [
            new OA\Parameter(name: 'verification', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'expires', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'signature', in: 'query', required: true, schema: new OA\Schema(type: 'string')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Файл (PDF, JPG или PNG)', content: new OA\MediaType(mediaType: 'application/octet-stream', schema: new OA\Schema(type: 'string', format: 'binary'))),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
        ])]
    public function verificationDocument() {}

    #[OA\Get(path: '/admin/verified-domains', operationId: 'adminDomains', summary: 'Официальные почтовые домены банков', security: self::AUTH, tags: ['Admin'],
        description: 'Код подтверждения банка уходит только на почту в этих доменах; сотрудников тоже приглашают только на них.',
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/VerifiedDomain')),
            ])),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
        ])]
    public function domains() {}

    #[OA\Post(path: '/admin/verified-domains', operationId: 'adminDomainAdd', summary: 'Добавить домен банка', security: self::AUTH, tags: ['Admin'],
        description: '«HR@Kapitalbank.UZ» приводится к «kapitalbank.uz». Домен не может повторяться.',
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['bank_slug', 'domain'], properties: [
            new OA\Property(property: 'bank_slug', type: 'string', example: 'kapital'),
            new OA\Property(property: 'domain', type: 'string', example: 'kapitalbank.uz'),
        ])),
        responses: [
            new OA\Response(response: 201, description: 'Добавлен', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/VerifiedDomain')])),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
        ])]
    public function addDomain() {}

    #[OA\Delete(path: '/admin/verified-domains/{domain}', operationId: 'adminDomainRemove', summary: 'Удалить домен банка', security: self::AUTH, tags: ['Admin'],
        parameters: [new OA\Parameter(name: 'domain', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(ref: '#/components/responses/NoContent', response: 204),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
        ])]
    public function removeDomain() {}

    // ---------- Подключение банков ----------

    #[OA\Get(path: '/admin/bank-requests', operationId: 'adminBankRequests', summary: 'Заявки банков на подключение', security: self::AUTH, tags: ['Admin'],
        description: 'open — новые и в работе. В meta.counts — число заявок по каждому статусу.',
        parameters: [
            new OA\Parameter(name: 'status', in: 'query', schema: new OA\Schema(type: 'string', default: 'open', enum: ['open', 'new', 'in_progress', 'connected', 'rejected', 'all'])),
            new OA\Parameter(name: 'q', in: 'query', description: 'Организация, контакт, почта, телефон', schema: new OA\Schema(type: 'string')),
            new OA\Parameter(ref: '#/components/parameters/Page'),
            new OA\Parameter(ref: '#/components/parameters/PerPage'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/AdminBankRequest')),
                new OA\Property(property: 'meta', allOf: [
                    new OA\Schema(ref: '#/components/schemas/PageMeta'),
                    new OA\Schema(properties: [new OA\Property(property: 'counts', type: 'object', example: ['new' => 2, 'in_progress' => 1, 'connected' => 5, 'rejected' => 0])]),
                ]),
            ])),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
        ])]
    public function bankRequests() {}

    #[OA\Patch(path: '/admin/bank-requests/{id}', operationId: 'adminBankRequestUpdate', summary: 'Статус и заметка по заявке', security: self::AUTH, tags: ['Admin'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(properties: [
            new OA\Property(property: 'status', type: 'string', enum: ['new', 'in_progress', 'connected', 'rejected']),
            new OA\Property(property: 'admin_note', type: 'string', nullable: true, maxLength: 2000),
        ])),
        responses: [
            new OA\Response(response: 200, description: 'OK'),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
        ])]
    public function updateBankRequest() {}

    #[OA\Delete(path: '/admin/bank-requests/{id}', operationId: 'adminBankRequestDelete', summary: 'Удалить заявку (спам)', security: self::AUTH, tags: ['Admin'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(ref: '#/components/responses/NoContent', response: 204)])]
    public function deleteBankRequest() {}

    #[OA\Get(path: '/admin/invitations', operationId: 'adminInvitations', summary: 'Приглашения в команды банков', security: self::AUTH, tags: ['Admin'],
        parameters: [
            new OA\Parameter(name: 'status', in: 'query', schema: new OA\Schema(type: 'string', default: 'pending', enum: ['pending', 'accepted', 'revoked', 'expired', 'all'])),
            new OA\Parameter(name: 'q', in: 'query', description: 'Почта или название банка', schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'company_id', in: 'query', schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(ref: '#/components/parameters/Page'),
            new OA\Parameter(ref: '#/components/parameters/PerPage'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/AdminInvitation')),
                new OA\Property(property: 'meta', ref: '#/components/schemas/PageMeta'),
            ])),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
        ])]
    public function invitations() {}

    #[OA\Post(path: '/admin/invitations', operationId: 'adminInvite', summary: 'Пригласить в команду банка (в т.ч. владельца)', security: self::AUTH, tags: ['Admin'],
        description: 'Банк — company_id, или bank_key из справочника (карточка банка создаётся, если её ещё нет), или company_name для организации вне справочника. Приглашение от администратора подтверждает банк. Письмо уходит на почту; url возвращается один раз. bank_request_id переводит заявку «в работу» с пометкой.',
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['email', 'role'], properties: [
            new OA\Property(property: 'company_id', type: 'integer', nullable: true),
            new OA\Property(property: 'bank_key', type: 'string', nullable: true, example: 'kapital'),
            new OA\Property(property: 'company_name', type: 'string', nullable: true, maxLength: 150),
            new OA\Property(property: 'email', type: 'string', format: 'email', example: 'hr@kapitalbank.uz'),
            new OA\Property(property: 'role', type: 'string', enum: ['owner', 'admin', 'recruiter']),
            new OA\Property(property: 'bank_request_id', type: 'integer', nullable: true),
        ])),
        responses: [
            new OA\Response(response: 201, description: 'Приглашение отправлено', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', ref: '#/components/schemas/AdminInvitation'),
                new OA\Property(property: 'url', type: 'string', format: 'uri', description: 'Ссылка-приглашение, показывается один раз'),
            ])),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
        ])]
    public function invite() {}

    #[OA\Post(path: '/admin/invitations/{id}/revoke', operationId: 'adminInvitationRevoke', summary: 'Отозвать приглашение', security: self::AUTH, tags: ['Admin'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/AdminInvitation')])),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
        ])]
    public function revokeInvitation() {}

    #[OA\Get(path: '/admin/members', operationId: 'adminMembers', summary: 'Команды банков', security: self::AUTH, tags: ['Admin'],
        parameters: [
            new OA\Parameter(name: 'q', in: 'query', description: 'Имя, почта или банк', schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'company_id', in: 'query', schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'role', in: 'query', schema: new OA\Schema(type: 'string', enum: ['owner', 'admin', 'recruiter'])),
            new OA\Parameter(ref: '#/components/parameters/Page'),
            new OA\Parameter(ref: '#/components/parameters/PerPage'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/AdminMember')),
                new OA\Property(property: 'meta', ref: '#/components/schemas/PageMeta'),
            ])),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
        ])]
    public function members() {}

    #[OA\Patch(path: '/admin/members/{id}', operationId: 'adminMemberUpdate', summary: 'Сменить роль в команде', security: self::AUTH, tags: ['Admin'],
        description: 'Единственного владельца банка понизить нельзя (422) — сначала назначьте другого владельца.',
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['role'], properties: [
            new OA\Property(property: 'role', type: 'string', enum: ['owner', 'admin', 'recruiter']),
        ])),
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/AdminMember')])),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
        ])]
    public function updateMember() {}

    #[OA\Delete(path: '/admin/members/{id}', operationId: 'adminMemberRemove', summary: 'Убрать из команды банка', security: self::AUTH, tags: ['Admin'],
        description: 'Доступ к откликам и резюме банка закрывается сразу, аккаунт остаётся.',
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(ref: '#/components/responses/NoContent', response: 204)])]
    public function removeMember() {}

    #[OA\Patch(path: '/admin/companies/{company}/seats', operationId: 'adminCompanySeats', summary: 'Лимит мест в команде банка', security: self::AUTH, tags: ['Admin'],
        parameters: [new OA\Parameter(ref: '#/components/parameters/CompanyId')],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['seats_limit'], properties: [
            new OA\Property(property: 'seats_limit', type: 'integer', minimum: 1, maximum: 500),
        ])),
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/TeamSeats')])),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
        ])]
    public function seats() {}
}
