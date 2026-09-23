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

    // PostGIS: geography-колонки и GIST-индексы для карты.
    // false — карта работает на обычных lat/lng (btree), расширение не требуется.
    'postgis' => filter_var(env('JOBFLOW_POSTGIS', true), FILTER_VALIDATE_BOOL),

    // Языки справочников (поля name jsonb)
    'locales' => ['uz', 'ru', 'en'],
];
