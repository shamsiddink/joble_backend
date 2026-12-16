<?php

return [

    // Сколько дней живёт вакансия после публикации, если тариф не задал иное
    'offer_ttl_days' => (int) env('JOBFLOW_OFFER_TTL_DAYS', 30),

    // Размер страницы ленты по умолчанию и максимум
    'per_page' => (int) env('JOBFLOW_PER_PAGE', 20),
    'per_page_max' => 50,

    // Валюта, в которой хранится нормализованная зарплата (offers.salary_*_uzs)
    'base_currency' => 'UZS',

    // Приведение периода к месяцу — те же коэффициенты, что в SQL-функции recalc_offer_salary()
    'period_to_month' => [
        'hour' => 168,
        'day' => 21,
        'month' => 1,
        'year' => 1 / 12,
    ],

    // Курсы ЦБ Республики Узбекистан (команда rates:fetch)
    'cbu_rates_url' => env('JOBFLOW_CBU_RATES_URL', 'https://cbu.uz/ru/arkhiv-kursov-valyut/json/'),

    // Загрузка файлов
    'cv_max_kb' => (int) env('JOBFLOW_CV_MAX_KB', 5120),
    'cv_mimes' => ['pdf', 'doc', 'docx'],
    'logo_max_kb' => 1024,
    'logo_mimes' => ['png', 'jpg', 'jpeg', 'webp', 'svg'],

    // Кэш счётчиков фасетов (секунды)
    'facets_cache_ttl' => 60,

    /*
    | Сроки кэша в секундах. 0 отключает кэш конкретного блока.
    | Ключи живут в Redis по группам (см. App\Support\Cache\Cached) и сбрасываются
    | наблюдателями моделей, поэтому сроки можно держать длинными.
    */
    'cache' => [
        'dictionaries' => env('JOBFLOW_CACHE_DICTIONARIES', 3600),
        'banks' => env('JOBFLOW_CACHE_BANKS', 900),
        'companies' => env('JOBFLOW_CACHE_COMPANIES', 300),
        'facets' => env('JOBFLOW_CACHE_FACETS', 180),
        'map' => env('JOBFLOW_CACHE_MAP', 180),
        'offer' => env('JOBFLOW_CACHE_OFFER', 300),
        'feed' => env('JOBFLOW_CACHE_FEED', 60),
    ],

    // Адрес фронтенда: письма со сбросом пароля ведут туда
    'site_url' => env('JOBFLOW_SITE_URL', 'http://localhost:3000'),

    // Основной домен площадки: поддомен acme.jobflow.uz выбирает рабочее пространство.
    // Пусто — пространство выбирается только заголовком X-Tenant.
    'tenant_domain' => env('JOBFLOW_TENANT_DOMAIN'),

    // PostGIS: geography-колонки и GIST-индексы для карты.
    // false — карта работает на обычных lat/lng (btree), расширение не требуется.
    'postgis' => filter_var(env('JOBFLOW_POSTGIS', true), FILTER_VALIDATE_BOOL),

    // Языки справочников (поля name jsonb)
    'locales' => ['uz', 'ru', 'en'],

    // Подтверждение банка (кабинет → «Подтверждение банка», очередь в /admin → «Проверка банков»)
    // Подключение банков и команды рекрутеров
    // Жалобы на вакансии: после стольких открытых жалоб опубликованная вакансия снимается
    // с показа и уходит на модерацию (0 — не снимать автоматически)
    'reports' => [
        'auto_moderation' => (int) env('JOBFLOW_REPORTS_AUTO_MODERATION', 3),
    ],

    // Вход по коду на почту (сотрудники банков — только так)
    'login_code' => [
        'ttl_minutes' => (int) env('JOBFLOW_LOGIN_CODE_TTL', 10),
        'max_attempts' => 5,
        'resend_seconds' => 60,
        'per_hour' => 6,
    ],

    'team' => [
        // false (по умолчанию) — банк подключает только администратор площадки приглашением владельца;
        // самому создать или «забрать» банк через POST /employer/companies нельзя
        'self_registration' => filter_var(env('JOBFLOW_BANK_SELF_REGISTRATION', false), FILTER_VALIDATE_BOOL),
        // Срок жизни ссылки-приглашения
        'invitation_ttl_days' => (int) env('JOBFLOW_INVITATION_TTL_DAYS', 7),
    ],

    'verification' => [
        // Код из письма на рабочую почту: срок жизни и число попыток ввода
        'code_ttl_minutes' => (int) env('JOBFLOW_VERIFY_CODE_TTL', 15),
        'max_attempts' => (int) env('JOBFLOW_VERIFY_MAX_ATTEMPTS', 5),
        // Опубликовать вакансию можно только от подтверждённого банка (модерация и «возобновить»)
        'require_for_publish' => filter_var(env('JOBFLOW_REQUIRE_VERIFIED_FOR_PUBLISH', true), FILTER_VALIDATE_BOOL),
        // Публичные почтовые сервисы: с них подтвердить банк нельзя
        'public_email_domains' => [
            'gmail.com', 'googlemail.com', 'mail.ru', 'yandex.ru', 'yandex.com', 'ya.ru', 'inbox.ru', 'bk.ru', 'list.ru',
            'outlook.com', 'hotmail.com', 'live.com', 'yahoo.com', 'icloud.com', 'me.com', 'proton.me', 'protonmail.com',
            'rambler.ru', 'gmx.com', 'aol.com',
        ],
    ],
];
