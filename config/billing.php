<?php

/*
| Тарифы подписки работодателя. Значения повторяют src/lib/billing/config.ts на фронте —
| цены считает сервер, клиент показывает то же самое.
*/

return [
    'currency' => 'UZS',

    // Сколько месяцев покрывает один платёж
    'periods' => [
        'monthly' => 1,
        'annual' => 12,
    ],

    'plans' => [
        'free' => ['rank' => 0, 'prices' => ['monthly' => 0, 'annual' => 0], 'custom' => false],
        'start' => ['rank' => 1, 'prices' => ['monthly' => 199000, 'annual' => 1910000], 'custom' => false],
        'business' => ['rank' => 2, 'prices' => ['monthly' => 499000, 'annual' => 4790000], 'custom' => false],
        'pro' => ['rank' => 3, 'prices' => ['monthly' => 999000, 'annual' => 9590000], 'custom' => false],
        // Enterprise — цена по договорённости, оформляется через отдел продаж
        'enterprise' => ['rank' => 4, 'prices' => [], 'custom' => true],
    ],

    // Промо-кампании: ['percent_off' => 20, 'plans' => ['pro'], 'periods' => ['annual'], 'starts_at' => ..., 'ends_at' => ...]
    'promotions' => [],

    'rules' => [
        // Засчитывать остаток текущего периода при повышении тарифа
        'prorate_upgrades' => true,
        // Понижение и «год → месяц» — с конца оплаченного периода
        'downgrade_at_period_end' => true,
        // Округление зачёта вниз до тысячи сумов
        'credit_rounding' => 1000,
    ],

    // Способы оплаты с привязкой карты — по ним возможно автосписание
    'recurring_methods' => ['card', 'payme', 'click'],

    // Куда уводить на оплату; null — подписка активируется сразу (песочница)
    'payment_url_template' => env('JOBFLOW_PAYMENT_URL'),
];
