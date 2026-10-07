<?php

/*
| Доступ фронта к API из браузера. Авторизация идёт токеном в заголовке,
| куки не используются, поэтому supports_credentials выключен.
*/

return [
    'paths' => ['api/*'],

    'allowed_methods' => ['*'],

    // Список источников через запятую: CORS_ALLOWED_ORIGINS=https://gostaff.uz,https://www.gostaff.uz
    'allowed_origins' => array_map('trim', explode(',', (string) env('CORS_ALLOWED_ORIGINS', '*'))),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    // ETag нужен браузеру для условных запросов, X-Tenant — для выбранного пространства
    'exposed_headers' => ['ETag', 'X-Tenant'],

    'max_age' => 3600,

    'supports_credentials' => false,
];
