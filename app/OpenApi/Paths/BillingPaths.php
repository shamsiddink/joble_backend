<?php

namespace App\OpenApi\Paths;

use OpenApi\Attributes as OA;

class BillingPaths
{
    #[OA\Get(path: '/employer/subscription', operationId: 'employerSubscription', summary: 'Текущая подписка', security: [['bearerAuth' => []]], tags: ['Employer: billing'],
        description: 'null — подписки нет, кабинет работает на тарифе Free.',
        parameters: [new OA\Parameter(ref: '#/components/parameters/TenantHeader')],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', ref: '#/components/schemas/Subscription', nullable: true),
            ])),
            new OA\Response(ref: '#/components/responses/Unauthenticated', response: 401),
        ])]
    public function show() {}

    #[OA\Post(path: '/employer/subscription', operationId: 'employerSubscriptionCheckout', summary: 'Оформить или сменить тариф', security: [['bearerAuth' => []]], tags: ['Employer: billing'],
        description: "Повышение и «месяц → год» — сразу, с зачётом остатка текущего периода.\nПонижение и «год → месяц» — отложенной сменой с конца оплаченного периода, счёт при этом не выставляется.\nСуммы считает сервер; payment_url не null — оплату нужно завершить у провайдера.",
        parameters: [new OA\Parameter(ref: '#/components/parameters/TenantHeader')],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['plan', 'billing_period', 'payment_method'], properties: [
            new OA\Property(property: 'plan', type: 'string', enum: ['free', 'start', 'business', 'pro', 'enterprise'], example: 'pro'),
            new OA\Property(property: 'billing_period', type: 'string', enum: ['monthly', 'annual'], example: 'annual'),
            new OA\Property(property: 'payment_method', type: 'string', example: 'card'),
        ])),
        responses: [
            new OA\Response(response: 201, description: 'Подписка оформлена', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', properties: [
                    new OA\Property(property: 'subscription', ref: '#/components/schemas/Subscription'),
                    new OA\Property(property: 'invoice', ref: '#/components/schemas/SubscriptionInvoice', nullable: true),
                    new OA\Property(property: 'payment_url', type: 'string', nullable: true),
                ], type: 'object'),
            ])),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
        ])]
    public function store() {}

    #[OA\Get(path: '/employer/subscription/invoices', operationId: 'employerSubscriptionInvoices', summary: 'Счета подписки', security: [['bearerAuth' => []]], tags: ['Employer: billing'],
        parameters: [new OA\Parameter(ref: '#/components/parameters/TenantHeader')],
        responses: [new OA\Response(response: 200, description: 'Новые сверху', content: new OA\JsonContent(properties: [
            new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/SubscriptionInvoice')),
        ]))])]
    public function invoices() {}

    #[OA\Post(path: '/employer/subscription/cancel', operationId: 'employerSubscriptionCancel', summary: 'Отключить автопродление', security: [['bearerAuth' => []]], tags: ['Employer: billing'],
        description: 'Доступ сохраняется до current_period_end.',
        parameters: [new OA\Parameter(ref: '#/components/parameters/TenantHeader')],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/Subscription')])),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
        ])]
    public function cancel() {}

    #[OA\Post(path: '/employer/subscription/resume', operationId: 'employerSubscriptionResume', summary: 'Вернуть автопродление', security: [['bearerAuth' => []]], tags: ['Employer: billing'],
        parameters: [new OA\Parameter(ref: '#/components/parameters/TenantHeader')],
        responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/Subscription')]))])]
    public function resume() {}

    #[OA\Delete(path: '/employer/subscription/scheduled-change', operationId: 'employerSubscriptionScheduledChangeDelete', summary: 'Отменить отложенную смену тарифа', security: [['bearerAuth' => []]], tags: ['Employer: billing'],
        parameters: [new OA\Parameter(ref: '#/components/parameters/TenantHeader')],
        responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/Subscription')]))])]
    public function destroyScheduledChange() {}

    #[OA\Post(path: '/employer/subscription/invoices/{invoice}/paid', operationId: 'employerSubscriptionInvoicePaid', summary: 'Подтвердить оплату счёта', security: [['bearerAuth' => []]], tags: ['Employer: billing'],
        description: 'Вызывается после возврата от платёжного провайдера: счёт переходит в paid, подписка — в active.',
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/TenantHeader'),
            new OA\Parameter(name: 'invoice', in: 'path', required: true, schema: new OA\Schema(type: 'string'), example: 'inv_3c1b9a7e5d2f4086'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/SubscriptionInvoice')])),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
        ])]
    public function markPaid() {}

    #[OA\Get(path: '/offers/{offer}/screening', operationId: 'offerScreening', summary: 'Вопросы отбора вакансии', tags: ['Offers'],
        description: 'Публично, используется формой отклика.',
        parameters: [new OA\Parameter(ref: '#/components/parameters/OfferId')],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/ScreeningQuestion')),
            ])),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
        ])]
    public function screening() {}

    #[OA\Put(path: '/employer/offers/{offer}/screening', operationId: 'employerOfferScreening', summary: 'Изменить вопросы отбора', security: [['bearerAuth' => []]], tags: ['Employer: offers'],
        parameters: [new OA\Parameter(ref: '#/components/parameters/OfferId')],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['questions'], properties: [
            new OA\Property(property: 'questions', type: 'array', maxItems: 12, items: new OA\Items(ref: '#/components/schemas/ScreeningQuestion')),
        ])),
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/ScreeningQuestion')),
            ])),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
        ])]
    public function updateScreening() {}
}
