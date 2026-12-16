<?php

namespace App\OpenApi\Paths;

use OpenApi\Attributes as OA;

/**
 * Вход без пароля и через соцсети.
 * Сотрудники банков — только код на корпоративную почту; соискатели — пароль, код или Google / GitHub / Apple / Telegram.
 */
class SignInPaths
{
    #[OA\Post(path: '/auth/identify', operationId: 'authIdentify', summary: 'Как входить с этой почтой', tags: ['Auth'],
        description: 'Первый шаг окна входа. code — сотрудник банка или почта на домене банка: только код. password — остальные: пароль, код или соцсети. '
            .'Для неизвестной почты ответ тот же, что для существующей, — по нему нельзя узнать, кто зарегистрирован.',
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['email'], properties: [
            new OA\Property(property: 'email', type: 'string', format: 'email', example: 'hr@kapitalbank.uz'),
        ])),
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', properties: [new OA\Property(property: 'method', type: 'string', enum: ['code', 'password'])], type: 'object'),
            ])),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
            new OA\Response(ref: '#/components/responses/TooManyRequests', response: 429),
        ])]
    public function identify() {}

    #[OA\Post(path: '/auth/code/send', operationId: 'authCodeSend', summary: 'Отправить код входа на почту', tags: ['Auth'],
        description: 'Шестизначный код, живёт 10 минут (JOBFLOW_LOGIN_CODE_TTL). Повторно — не чаще раза в минуту, не больше 6 в час на почту (429 с retry_after). '
            .'Прежние коды этой почты перестают действовать. Ответ одинаковый для любой почты.',
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['email'], properties: [
            new OA\Property(property: 'email', type: 'string', format: 'email'),
        ])),
        responses: [
            new OA\Response(response: 200, description: 'Отправлен', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string'),
                new OA\Property(property: 'resend_after', type: 'integer', example: 60),
                new OA\Property(property: 'ttl_minutes', type: 'integer', example: 10),
            ])),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
            new OA\Response(response: 429, description: 'Слишком часто', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string'),
                new OA\Property(property: 'retry_after', type: 'integer'),
            ])),
        ])]
    public function sendCode() {}

    #[OA\Post(path: '/auth/code/verify', operationId: 'authCodeVerify', summary: 'Войти по коду', tags: ['Auth'],
        description: 'Пять попыток на код, затем он сгорает. Если аккаунта с этой почтой ещё нет, он создаётся — нужно full_name; '
            .'без него 422 с code=name_required, при этом код не тратится. Почта считается подтверждённой.',
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['email', 'code'], properties: [
            new OA\Property(property: 'email', type: 'string', format: 'email'),
            new OA\Property(property: 'code', type: 'string', example: '482913'),
            new OA\Property(property: 'full_name', type: 'string', nullable: true, description: 'Только для новой почты'),
            new OA\Property(property: 'locale', type: 'string', enum: ['uz', 'ru', 'en']),
            new OA\Property(property: 'device_name', type: 'string'),
        ])),
        responses: [
            new OA\Response(response: 200, description: 'Вход', content: new OA\JsonContent(ref: '#/components/schemas/AuthToken')),
            new OA\Response(response: 201, description: 'Аккаунт создан и выполнен вход', content: new OA\JsonContent(ref: '#/components/schemas/AuthToken')),
            new OA\Response(response: 403, description: 'Аккаунт заблокирован', content: new OA\JsonContent(ref: '#/components/schemas/Error')),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
        ])]
    public function verifyCode() {}

    #[OA\Get(path: '/auth/social/providers', operationId: 'socialProviders', summary: 'Какие соцсети подключены', tags: ['Auth'],
        description: 'Только провайдеры с заданными ключами (.env). telegram_bot — имя бота для виджета Telegram.',
        responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [
            new OA\Property(property: 'data', properties: [
                new OA\Property(property: 'providers', type: 'array', items: new OA\Items(type: 'string', enum: ['google', 'github', 'apple', 'telegram'])),
                new OA\Property(property: 'telegram_bot', type: 'string', nullable: true),
                new OA\Property(property: 'telegram_bot_id', type: 'integer', nullable: true, description: 'Для Telegram.Login.auth на сайте'),
            ], type: 'object'),
        ]))])]
    public function providers() {}

    #[OA\Get(path: '/auth/social/{provider}/redirect', operationId: 'socialRedirect', summary: 'Войти через Google / GitHub / Apple', tags: ['Auth'],
        description: 'Открывается в браузере: 302 к провайдеру. После входа провайдер вернёт на /auth/social/{provider}/callback, '
            .'а оттуда — на сайт {JOBFLOW_SITE_URL}/auth/social?ticket=…&return=… (или ?error=…). return — только путь на сайте.',
        parameters: [
            new OA\Parameter(name: 'provider', in: 'path', required: true, schema: new OA\Schema(type: 'string', enum: ['google', 'github', 'apple'])),
            new OA\Parameter(name: 'return', in: 'query', description: 'Куда вернуть на сайте, например /vacancies/123', schema: new OA\Schema(type: 'string')),
        ],
        responses: [new OA\Response(response: 302, description: 'К провайдеру')])]
    public function redirect() {}

    #[OA\Post(path: '/auth/social/{provider}/callback', operationId: 'socialCallback', summary: 'Возврат от провайдера', tags: ['Auth'],
        description: 'Этот адрес указывают у провайдера как redirect URI: {APP_URL}/api/v1/auth/social/{provider}/callback. Google и GitHub приходят GET, Apple — POST-формой. '
            .'Ошибки на сайте (?error=): state — ссылка устарела, denied — вход отменён, provider — провайдер не ответил, use_code — сотрудник банка, blocked — аккаунт заблокирован.',
        parameters: [new OA\Parameter(name: 'provider', in: 'path', required: true, schema: new OA\Schema(type: 'string', enum: ['google', 'github', 'apple']))],
        responses: [new OA\Response(response: 302, description: 'На сайт с билетом или ошибкой')])]
    public function callback() {}

    #[OA\Post(path: '/auth/social/exchange', operationId: 'socialExchange', summary: 'Обменять билет на токен', tags: ['Auth'],
        description: 'Билет из адреса /auth/social?ticket=… одноразовый и живёт минуту — токен входа в адрес страницы не попадает.',
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['ticket'], properties: [
            new OA\Property(property: 'ticket', type: 'string'),
            new OA\Property(property: 'device_name', type: 'string'),
        ])),
        responses: [
            new OA\Response(response: 200, description: 'Вход', content: new OA\JsonContent(ref: '#/components/schemas/AuthToken')),
            new OA\Response(response: 201, description: 'Аккаунт создан', content: new OA\JsonContent(ref: '#/components/schemas/AuthToken')),
            new OA\Response(response: 401, description: 'Билет недействителен (code=ticket)', content: new OA\JsonContent(ref: '#/components/schemas/ErrorWithCode')),
        ])]
    public function exchange() {}

    #[OA\Post(path: '/auth/social/telegram', operationId: 'socialTelegram', summary: 'Войти через Telegram', tags: ['Auth'],
        description: 'Данные от Telegram Login Widget как есть. Подпись проверяется токеном бота, данные не старше суток. '
            .'У аккаунта через Telegram почты нет — её можно добавить позже. Сотрудникам банков — 422 с code=use_code.',
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['id', 'auth_date', 'hash'], properties: [
            new OA\Property(property: 'id', type: 'integer'),
            new OA\Property(property: 'first_name', type: 'string'),
            new OA\Property(property: 'last_name', type: 'string'),
            new OA\Property(property: 'username', type: 'string'),
            new OA\Property(property: 'photo_url', type: 'string'),
            new OA\Property(property: 'auth_date', type: 'integer'),
            new OA\Property(property: 'hash', type: 'string'),
            new OA\Property(property: 'locale', type: 'string', enum: ['uz', 'ru', 'en']),
        ])),
        responses: [
            new OA\Response(response: 200, description: 'Вход', content: new OA\JsonContent(ref: '#/components/schemas/AuthToken')),
            new OA\Response(response: 201, description: 'Аккаунт создан', content: new OA\JsonContent(ref: '#/components/schemas/AuthToken')),
            new OA\Response(response: 401, description: 'Подпись не сошлась (signature) или данные устарели (expired)', content: new OA\JsonContent(ref: '#/components/schemas/ErrorWithCode')),
            new OA\Response(response: 422, description: 'Сотрудник банка (use_code)', content: new OA\JsonContent(ref: '#/components/schemas/ErrorWithCode')),
        ])]
    public function telegram() {}
}
