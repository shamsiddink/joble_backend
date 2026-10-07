<?php

namespace App\OpenApi\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(schema: 'Subscription', description: 'Подписка кабинета работодателя', properties: [
    new OA\Property(property: 'id', type: 'string', example: 'sub_9f2c1a8b7d6e5f40'),
    new OA\Property(property: 'plan', type: 'string', enum: ['free', 'start', 'business', 'pro', 'enterprise']),
    new OA\Property(property: 'billing_period', type: 'string', enum: ['monthly', 'annual']),
    new OA\Property(property: 'price', type: 'integer', description: 'Снимок цены периода на момент оформления', example: 199000),
    new OA\Property(property: 'currency', type: 'string', example: 'UZS'),
    new OA\Property(property: 'status', type: 'string', enum: ['active', 'pending_payment', 'past_due', 'cancelled', 'expired']),
    new OA\Property(property: 'started_at', type: 'string', format: 'date-time'),
    new OA\Property(property: 'current_period_start', type: 'string', format: 'date-time'),
    new OA\Property(property: 'current_period_end', type: 'string', format: 'date-time'),
    new OA\Property(property: 'next_billing_date', type: 'string', format: 'date-time', nullable: true),
    new OA\Property(property: 'auto_renew', type: 'boolean'),
    new OA\Property(property: 'cancelled_at', type: 'string', format: 'date-time', nullable: true),
    new OA\Property(property: 'payment_method', type: 'string', example: 'card'),
    new OA\Property(property: 'scheduled_change', nullable: true, description: 'Отложенная смена тарифа с конца оплаченного периода', properties: [
        new OA\Property(property: 'plan', type: 'string'),
        new OA\Property(property: 'billing_period', type: 'string'),
        new OA\Property(property: 'effective_at', type: 'string', format: 'date-time'),
    ], type: 'object'),
])]
#[OA\Schema(schema: 'SubscriptionInvoice', properties: [
    new OA\Property(property: 'id', type: 'string', example: 'inv_3c1b9a7e5d2f4086'),
    new OA\Property(property: 'number', type: 'string', example: 'GS-2026-000001'),
    new OA\Property(property: 'subscription_id', type: 'string'),
    new OA\Property(property: 'plan', type: 'string'),
    new OA\Property(property: 'billing_period', type: 'string', enum: ['monthly', 'annual']),
    new OA\Property(property: 'issued_at', type: 'string', format: 'date-time'),
    new OA\Property(property: 'period_start', type: 'string', format: 'date-time'),
    new OA\Property(property: 'period_end', type: 'string', format: 'date-time'),
    new OA\Property(property: 'amount', type: 'integer', description: 'Цена периода по прайсу', example: 9590000),
    new OA\Property(property: 'credit', type: 'integer', description: 'Зачёт остатка прошлого периода', example: 198000),
    new OA\Property(property: 'total', type: 'integer', description: 'К оплате', example: 9392000),
    new OA\Property(property: 'currency', type: 'string', example: 'UZS'),
    new OA\Property(property: 'status', type: 'string', enum: ['paid', 'pending', 'void']),
    new OA\Property(property: 'payment_method', type: 'string'),
])]
#[OA\Schema(schema: 'ScreeningQuestion', description: 'Вопрос отбора кандидата', required: ['id', 'type', 'text', 'weight'], properties: [
    new OA\Property(property: 'id', type: 'string', example: 'a1b2c3'),
    new OA\Property(property: 'type', type: 'string', enum: ['yesno', 'choice', 'number', 'text']),
    new OA\Property(property: 'text', type: 'string', example: 'Готовы работать в офисе в Ташкенте?'),
    new OA\Property(property: 'options', type: 'array', description: 'Варианты для type=choice', items: new OA\Items(type: 'string')),
    new OA\Property(property: 'weight', type: 'integer', minimum: 1, maximum: 3, description: 'Важность в итоговом балле'),
    new OA\Property(property: 'rule', nullable: true, description: 'Стоп-фактор: expect у yesno, allowed у choice, min/max у number', properties: [
        new OA\Property(property: 'expect', type: 'string', enum: ['yes', 'no']),
        new OA\Property(property: 'allowed', type: 'array', items: new OA\Items(type: 'string')),
        new OA\Property(property: 'min', type: 'number'),
        new OA\Property(property: 'max', type: 'number'),
    ], type: 'object'),
])]
class BillingSchemas {}
