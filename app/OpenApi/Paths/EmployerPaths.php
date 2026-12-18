<?php

namespace App\OpenApi\Paths;

use OpenApi\Attributes as OA;

class EmployerPaths
{
    // ---------- Компании ----------

    #[OA\Get(path: '/employer/companies', operationId: 'employerCompanies', summary: 'Мои компании', security: [['bearerAuth' => []]], tags: ['Employer: companies'],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/Company')),
            ])),
            new OA\Response(ref: '#/components/responses/Unauthenticated', response: 401),
        ])]
    public function companies() {}

    #[OA\Post(path: '/employer/companies', operationId: 'employerCompanyCreate', summary: 'Создать компанию — только администратор площадки', security: [['bearerAuth' => []]], tags: ['Employer: companies'],
        description: 'Банк подключает администратор площадки приглашением владельца (см. Bank connection). Обычный пользователь получает 403 с code=invite_only — '
            .'фронтенд показывает форму заявки POST /bank-requests. Самостоятельная регистрация включается только настройкой JOBFLOW_BANK_SELF_REGISTRATION=true.',
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/CompanyInput')),
        responses: [
            new OA\Response(response: 201, description: 'Создано', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/Company')])),
            new OA\Response(ref: '#/components/responses/Unauthenticated', response: 401),
            new OA\Response(response: 403, description: 'Банк подключает администратор площадки', content: new OA\JsonContent(ref: '#/components/schemas/ErrorWithCode', example: ['message' => 'Банк подключает администратор площадки. Оставьте заявку на подключение — мы свяжемся с вами.', 'code' => 'invite_only'])),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
        ])]
    public function createCompany() {}

    #[OA\Get(path: '/employer/companies/{company}', operationId: 'employerCompanyShow', summary: 'Компания (для участника)', security: [['bearerAuth' => []]], tags: ['Employer: companies'],
        parameters: [new OA\Parameter(ref: '#/components/parameters/CompanyId')],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/Company')])),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
        ])]
    public function showCompany() {}

    #[OA\Put(path: '/employer/companies/{company}', operationId: 'employerCompanyUpdate', summary: 'Изменить компанию (owner/admin)', security: [['bearerAuth' => []]], tags: ['Employer: companies'],
        parameters: [new OA\Parameter(ref: '#/components/parameters/CompanyId')],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/CompanyInput')),
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/Company')])),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
        ])]
    public function updateCompany() {}

    #[OA\Post(path: '/employer/companies/{company}/logo', operationId: 'employerCompanyLogo', summary: 'Загрузить логотип', security: [['bearerAuth' => []]], tags: ['Employer: companies'],
        parameters: [new OA\Parameter(ref: '#/components/parameters/CompanyId')],
        requestBody: new OA\RequestBody(required: true, content: new OA\MediaType(mediaType: 'multipart/form-data', schema: new OA\Schema(
            required: ['logo'], properties: [new OA\Property(property: 'logo', type: 'string', format: 'binary', description: 'png, jpg, webp, svg до 1 МБ')]))),
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/Company')])),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
        ])]
    public function uploadLogo() {}

    #[OA\Get(path: '/employer/companies/{company}/members', operationId: 'employerMembers', summary: 'Участники компании', security: [['bearerAuth' => []]], tags: ['Employer: companies'],
        parameters: [new OA\Parameter(ref: '#/components/parameters/CompanyId')],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/Member')),
            ])),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
        ])]
    public function members() {}

    #[OA\Post(path: '/employer/companies/{company}/members', operationId: 'employerMemberAdd', summary: 'Сменить роль участника', security: [['bearerAuth' => []]], tags: ['Employer: companies'],
        description: 'Только смена роли того, кто уже в команде. Нового сотрудника добавляет приглашение: POST /employer/companies/{company}/invitations. Роль owner назначить нельзя.',
        parameters: [new OA\Parameter(ref: '#/components/parameters/CompanyId')],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['email', 'role'], properties: [
            new OA\Property(property: 'email', type: 'string', format: 'email', example: 'recruiter@example.uz'),
            new OA\Property(property: 'role', type: 'string', enum: ['admin', 'recruiter']),
        ])),
        responses: [
            new OA\Response(response: 200, description: 'Обновлённый список участников', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/Member')),
            ])),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
        ])]
    public function addMember() {}

    #[OA\Delete(path: '/employer/companies/{company}/members/{user}', operationId: 'employerMemberRemove', summary: 'Удалить участника', security: [['bearerAuth' => []]], tags: ['Employer: companies'],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/CompanyId'),
            new OA\Parameter(name: 'user', in: 'path', required: true, description: 'ID пользователя', schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(ref: '#/components/responses/NoContent', response: 204),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(response: 422, description: 'Нельзя удалить владельца', content: new OA\JsonContent(ref: '#/components/schemas/Error')),
        ])]
    public function removeMember() {}

    // ---------- Вакансии ----------

    #[OA\Get(path: '/employer/offers', operationId: 'employerOffers', summary: 'Вакансии моих компаний (все статусы)', security: [['bearerAuth' => []]], tags: ['Employer: offers'],
        parameters: [
            new OA\Parameter(name: 'company_id', in: 'query', schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'status', in: 'query', schema: new OA\Schema(type: 'string',
                enum: ['draft', 'moderation', 'published', 'paused', 'closed', 'expired', 'rejected'])),
            new OA\Parameter(name: 'q', in: 'query', description: 'Подстрока названия', schema: new OA\Schema(type: 'string')),
            new OA\Parameter(ref: '#/components/parameters/Page'),
            new OA\Parameter(ref: '#/components/parameters/PerPage'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/OfferCardPage')),
            new OA\Response(ref: '#/components/responses/Unauthenticated', response: 401),
        ])]
    public function offers() {}

    #[OA\Post(path: '/employer/offers', operationId: 'employerOfferCreate', summary: 'Создать вакансию (черновик)', security: [['bearerAuth' => []]], tags: ['Employer: offers'],
        description: 'Создаётся в статусе draft. Чтобы опубликовать — transition submit, затем модерация.',
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/OfferInput')),
        responses: [
            new OA\Response(response: 201, description: 'Создано', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/Offer')])),
            new OA\Response(ref: '#/components/responses/Unauthenticated', response: 401),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
        ])]
    public function createOffer() {}

    #[OA\Get(path: '/employer/offers/{offer}', operationId: 'employerOfferShow', summary: 'Вакансия (любой статус)', security: [['bearerAuth' => []]], tags: ['Employer: offers'],
        parameters: [new OA\Parameter(ref: '#/components/parameters/OfferId'), new OA\Parameter(ref: '#/components/parameters/Currency')],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/Offer')])),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
        ])]
    public function showOffer() {}

    #[OA\Put(path: '/employer/offers/{offer}', operationId: 'employerOfferUpdate', summary: 'Изменить вакансию (частично)', security: [['bearerAuth' => []]], tags: ['Employer: offers'],
        description: 'Переданные salaries / locations / skills заменяют текущие целиком. Закрытые и истёкшие менять нельзя (409).',
        parameters: [new OA\Parameter(ref: '#/components/parameters/OfferId')],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/OfferInput')),
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/Offer')])),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/Conflict', response: 409),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
        ])]
    public function updateOffer() {}

    #[OA\Delete(path: '/employer/offers/{offer}', operationId: 'employerOfferDelete', summary: 'Удалить черновик', security: [['bearerAuth' => []]], tags: ['Employer: offers'],
        parameters: [new OA\Parameter(ref: '#/components/parameters/OfferId')],
        responses: [
            new OA\Response(ref: '#/components/responses/NoContent', response: 204),
            new OA\Response(response: 403, description: 'Нет прав или вакансия не в статусе draft', content: new OA\JsonContent(ref: '#/components/schemas/Error')),
        ])]
    public function deleteOffer() {}

    #[OA\Post(path: '/employer/offers/{offer}/transition', operationId: 'employerOfferTransition', summary: 'Сменить статус вакансии', security: [['bearerAuth' => []]], tags: ['Employer: offers'],
        description: "submit: draft|rejected → moderation\npause: published → paused\nresume: paused → published (если не истекла)\nclose: published|paused|moderation → closed",
        parameters: [new OA\Parameter(ref: '#/components/parameters/OfferId')],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['action'], properties: [
            new OA\Property(property: 'action', type: 'string', enum: ['submit', 'pause', 'resume', 'close']),
        ])),
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/Offer')])),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/Conflict', response: 409),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
        ])]
    public function transition() {}

    #[OA\Get(path: '/employer/offers/{offer}/stats', operationId: 'employerOfferStats', summary: 'Статистика за 30 дней', security: [['bearerAuth' => []]], tags: ['Employer: offers'],
        parameters: [new OA\Parameter(ref: '#/components/parameters/OfferId')],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/OfferStats')),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
        ])]
    public function stats() {}

    // ---------- Отклики ----------

    #[OA\Get(path: '/employer/offers/{offer}/applications', operationId: 'employerApplications', summary: 'Отклики на вакансию', security: [['bearerAuth' => []]], tags: ['Employer: applications'],
        description: 'Отклики, CV и переписку видят только сотрудники подтверждённого банка; иначе 403 с code=no_bank или bank_not_verified.',
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/OfferId'),
            new OA\Parameter(name: 'status', in: 'query', schema: new OA\Schema(type: 'string',
                enum: ['new', 'viewed', 'shortlisted', 'interview', 'offer', 'hired', 'rejected', 'withdrawn'])),
            new OA\Parameter(ref: '#/components/parameters/Page'),
            new OA\Parameter(ref: '#/components/parameters/PerPage'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/ApplicationPage')),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
        ])]
    public function applications() {}

    #[OA\Get(path: '/employer/applications/{application}', operationId: 'employerApplicationShow', summary: 'Отклик с историей статусов', security: [['bearerAuth' => []]], tags: ['Employer: applications'],
        description: 'Первое открытие переводит отклик из new в viewed.',
        parameters: [new OA\Parameter(ref: '#/components/parameters/ApplicationId')],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/Application')])),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
        ])]
    public function showApplication() {}

    #[OA\Patch(path: '/employer/applications/{application}', operationId: 'employerApplicationUpdate', summary: 'Сменить статус отклика', security: [['bearerAuth' => []]], tags: ['Employer: applications'],
        description: 'Кандидат получает уведомление application.status_changed. Комментарий виден только работодателю.',
        parameters: [new OA\Parameter(ref: '#/components/parameters/ApplicationId')],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['status'], properties: [
            new OA\Property(property: 'status', type: 'string', enum: ['new', 'viewed', 'shortlisted', 'interview', 'offer', 'hired', 'rejected']),
            new OA\Property(property: 'comment', type: 'string', example: 'Сильный профиль, зовём на интервью'),
        ])),
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/Application')])),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
        ])]
    public function updateApplication() {}

    #[OA\Get(path: '/employer/applications/{application}/cv', operationId: 'employerApplicationCv', summary: 'Скачать резюме', security: [['bearerAuth' => []]], tags: ['Employer: applications'],
        parameters: [new OA\Parameter(ref: '#/components/parameters/ApplicationId')],
        responses: [
            new OA\Response(response: 200, description: 'Файл', content: new OA\MediaType(mediaType: 'application/octet-stream',
                schema: new OA\Schema(type: 'string', format: 'binary'))),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
        ])]
    public function cv() {}

    // ---------- Заказы ----------

    #[OA\Get(path: '/employer/orders', operationId: 'employerOrders', summary: 'Заказы моих компаний', security: [['bearerAuth' => []]], tags: ['Employer: orders'],
        parameters: [new OA\Parameter(ref: '#/components/parameters/Page'), new OA\Parameter(ref: '#/components/parameters/PerPage')],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(allOf: [
                new OA\Schema(ref: '#/components/schemas/Paginated'),
                new OA\Schema(properties: [new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/Order'))]),
            ])),
            new OA\Response(ref: '#/components/responses/Unauthenticated', response: 401),
        ])]
    public function orders() {}

    #[OA\Post(path: '/employer/orders', operationId: 'employerOrderCreate', summary: 'Заказать тариф (owner/admin)', security: [['bearerAuth' => []]], tags: ['Employer: orders'],
        description: 'Создаёт заказ в статусе pending. Приём оплаты (Payme / Click / Uzum) в проект не входит.',
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['company_id', 'plan'], properties: [
            new OA\Property(property: 'company_id', type: 'integer', example: 1),
            new OA\Property(property: 'plan', type: 'string', example: 'pro'),
            new OA\Property(property: 'offer_id', type: 'string', format: 'uuid', description: 'Вакансия, к которой применить тариф'),
            new OA\Property(property: 'provider', type: 'string', enum: ['payme', 'click', 'uzum', 'invoice']),
        ])),
        responses: [
            new OA\Response(response: 201, description: 'Создано', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/Order')])),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
        ])]
    public function createOrder() {}
}
