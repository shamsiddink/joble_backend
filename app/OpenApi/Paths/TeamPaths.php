<?php

namespace App\OpenApi\Paths;

use OpenApi\Attributes as OA;

/**
 * Подключение банка и команда: заявка с сайта, приглашения, подтверждение банка.
 * Банк подключает администратор площадки (приглашает владельца), владелец приглашает сотрудников.
 */
class TeamPaths
{
    // ---------- Заявка банка на подключение ----------

    #[OA\Post(path: '/bank-requests', operationId: 'bankRequestCreate', summary: 'Заявка банка на подключение', tags: ['Bank connection'],
        description: 'Форма на сайте вместо самостоятельной регистрации банка. Кабинета не даёт: администратор площадки связывается с банком и приглашает владельца. Лимит — 5 заявок в час с одного адреса.',
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['organization', 'contact_name', 'email', 'phone'], properties: [
            new OA\Property(property: 'bank_key', type: 'string', nullable: true, example: 'kapital', description: 'slug банка из справочника, если банк в нём есть'),
            new OA\Property(property: 'organization', type: 'string', maxLength: 150, example: 'Kapitalbank'),
            new OA\Property(property: 'contact_name', type: 'string', maxLength: 150, example: 'Дилноза Юсупова'),
            new OA\Property(property: 'position', type: 'string', nullable: true, maxLength: 150, example: 'HR-директор'),
            new OA\Property(property: 'email', type: 'string', format: 'email', example: 'hr@kapitalbank.uz'),
            new OA\Property(property: 'phone', type: 'string', example: '+998 71 200 00 00'),
            new OA\Property(property: 'note', type: 'string', nullable: true, maxLength: 2000),
        ])),
        responses: [
            new OA\Response(response: 201, description: 'Заявка принята', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', properties: [new OA\Property(property: 'status', type: 'string', example: 'new')], type: 'object'),
            ])),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
            new OA\Response(ref: '#/components/responses/TooManyRequests', response: 429),
        ])]
    public function bankRequest() {}

    // ---------- Приглашение по ссылке из письма ----------

    #[OA\Get(path: '/invitations/{token}', operationId: 'invitationShow', summary: 'Приглашение в команду банка по токену', tags: ['Bank connection'],
        description: 'Страница /invite/{token} на сайте. Доступно гостю. По account_exists фронтенд решает: показать вход или форму «имя и пароль».',
        parameters: [new OA\Parameter(name: 'token', in: 'path', required: true, description: 'Токен из ссылки в письме', schema: new OA\Schema(type: 'string'))],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/InvitationPreview')])),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
        ])]
    public function invitationShow() {}

    #[OA\Post(path: '/invitations/{token}/accept', operationId: 'invitationAccept', summary: 'Принять приглашение', tags: ['Bank connection'],
        description: 'С токеном входа (Authorization: Bearer) — приглашение принимается в текущий аккаунт; почта аккаунта должна совпадать с почтой приглашения, тело запроса не нужно. '
            .'Без токена — создаётся аккаунт с почтой приглашения: нужно только full_name, пароля нет (сотрудник банка входит по коду на почту). В ответе — токен входа. '
            .'Если аккаунт с этой почтой уже есть, гость получает 409 с code=login_required.',
        security: [[], ['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'token', in: 'path', required: true, schema: new OA\Schema(type: 'string'))],
        requestBody: new OA\RequestBody(required: false, content: new OA\JsonContent(properties: [
            new OA\Property(property: 'full_name', type: 'string', maxLength: 150, example: 'Азиза Каримова'),
            new OA\Property(property: 'locale', type: 'string', enum: ['uz', 'ru', 'en']),
            new OA\Property(property: 'device_name', type: 'string'),
        ])),
        responses: [
            new OA\Response(response: 200, description: 'Принято в существующий аккаунт (token = null)', content: new OA\JsonContent(ref: '#/components/schemas/InvitationAccepted')),
            new OA\Response(response: 201, description: 'Создан аккаунт, приглашение принято', content: new OA\JsonContent(ref: '#/components/schemas/InvitationAccepted')),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
            new OA\Response(response: 409, description: 'Аккаунт с этой почтой уже есть — нужно войти', content: new OA\JsonContent(ref: '#/components/schemas/ErrorWithCode', example: ['message' => 'Аккаунт с этой почтой уже есть. Войдите в него и примите приглашение.', 'code' => 'login_required'])),
            new OA\Response(response: 422, description: 'Приглашение уже принято, отозвано или просрочено; почта аккаунта не совпадает; не заполнены имя и пароль', content: new OA\JsonContent(ref: '#/components/schemas/ValidationError')),
        ])]
    public function invitationAccept() {}

    // ---------- Приглашения в кабинете работодателя ----------

    #[OA\Get(path: '/employer/companies/{company}/invitations', operationId: 'employerInvitations', summary: 'Ожидающие приглашения, места и домены банка (owner/admin)', security: [['bearerAuth' => []]], tags: ['Employer: team'],
        parameters: [new OA\Parameter(ref: '#/components/parameters/CompanyId')],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/TeamInvitationList')),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
        ])]
    public function invitations() {}

    #[OA\Post(path: '/employer/companies/{company}/invitations', operationId: 'employerInvitationCreate', summary: 'Пригласить сотрудника (owner/admin)', security: [['bearerAuth' => []]], tags: ['Employer: team'],
        description: 'Письмо со ссылкой уходит на указанную почту; ссылка действует 7 дней. Условия: банк подтверждён, почта в официальном домене банка (meta.domains), '
            .'в команде есть свободное место (meta.seats). Повторное приглашение на ту же почту заменяет прежнее. Владельца назначает только администратор площадки.',
        parameters: [new OA\Parameter(ref: '#/components/parameters/CompanyId')],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['email', 'role'], properties: [
            new OA\Property(property: 'email', type: 'string', format: 'email', example: 'recruiter@kapitalbank.uz'),
            new OA\Property(property: 'role', type: 'string', enum: ['admin', 'recruiter']),
        ])),
        responses: [
            new OA\Response(response: 201, description: 'Приглашение отправлено; в ответе обновлённый список', content: new OA\JsonContent(ref: '#/components/schemas/TeamInvitationList')),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(response: 422, description: 'Почта не в домене банка, домен не задан, нет мест, человек уже в команде, банк не подтверждён', content: new OA\JsonContent(ref: '#/components/schemas/ValidationError')),
            new OA\Response(ref: '#/components/responses/TooManyRequests', response: 429),
        ])]
    public function inviteMember() {}

    #[OA\Delete(path: '/employer/companies/{company}/invitations/{invitation}', operationId: 'employerInvitationRevoke', summary: 'Отозвать приглашение (owner/admin)', security: [['bearerAuth' => []]], tags: ['Employer: team'],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/CompanyId'),
            new OA\Parameter(name: 'invitation', in: 'path', required: true, description: 'ID приглашения', schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(ref: '#/components/responses/NoContent', response: 204),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
        ])]
    public function revokeInvitation() {}

    // ---------- Подтверждение банка ----------

    #[OA\Get(path: '/employer/companies/{company}/verification', operationId: 'employerVerification', summary: 'Статус подтверждения банка и последняя заявка (owner/admin)', security: [['bearerAuth' => []]], tags: ['Employer: team'],
        parameters: [new OA\Parameter(ref: '#/components/parameters/CompanyId')],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/CompanyVerificationState')])),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
        ])]
    public function verification() {}

    #[OA\Post(path: '/employer/companies/{company}/verification/email', operationId: 'employerVerificationEmail', summary: 'Отправить код на рабочую почту банка', security: [['bearerAuth' => []]], tags: ['Employer: team'],
        description: 'Публичные почты (gmail, mail.ru…) не принимаются. Если у банка задан официальный домен, подходит только почта на нём. Лимит — 5 писем за 10 минут.',
        parameters: [new OA\Parameter(ref: '#/components/parameters/CompanyId')],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['email'], properties: [
            new OA\Property(property: 'email', type: 'string', format: 'email', example: 'hr@kapitalbank.uz'),
        ])),
        responses: [
            new OA\Response(response: 201, description: 'Код отправлен', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/CompanyVerificationRequest')])),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(response: 409, description: 'Банк уже подтверждён', content: new OA\JsonContent(ref: '#/components/schemas/Error')),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
            new OA\Response(ref: '#/components/responses/TooManyRequests', response: 429),
        ])]
    public function verificationEmail() {}

    #[OA\Post(path: '/employer/companies/{company}/verification/confirm', operationId: 'employerVerificationConfirm', summary: 'Ввести код из письма', security: [['bearerAuth' => []]], tags: ['Employer: team'],
        description: 'Код с официального домена банка подтверждает банк сразу; с другого корпоративного домена заявка уходит модератору (status = pending_review).',
        parameters: [new OA\Parameter(ref: '#/components/parameters/CompanyId')],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['code'], properties: [
            new OA\Property(property: 'code', type: 'string', example: '468479', description: '6 цифр'),
        ])),
        responses: [
            new OA\Response(response: 200, description: 'Код принят', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/CompanyVerificationState')])),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(response: 422, description: 'Неверный или просроченный код, исчерпаны попытки', content: new OA\JsonContent(ref: '#/components/schemas/ValidationError')),
            new OA\Response(ref: '#/components/responses/TooManyRequests', response: 429),
        ])]
    public function verificationConfirm() {}

    #[OA\Post(path: '/employer/companies/{company}/verification/manual', operationId: 'employerVerificationManual', summary: 'Заявка на ручную проверку модератором', security: [['bearerAuth' => []]], tags: ['Employer: team'],
        parameters: [new OA\Parameter(ref: '#/components/parameters/CompanyId')],
        requestBody: new OA\RequestBody(required: true, content: new OA\MediaType(mediaType: 'multipart/form-data', schema: new OA\Schema(
            required: ['contact_name', 'contact_phone'], properties: [
                new OA\Property(property: 'contact_name', type: 'string', maxLength: 150),
                new OA\Property(property: 'contact_phone', type: 'string', example: '+998 90 123 45 67'),
                new OA\Property(property: 'note', type: 'string', maxLength: 1000),
                new OA\Property(property: 'document', type: 'string', format: 'binary', description: 'Письмо или доверенность: pdf, jpg, png до 5 МБ'),
            ]))),
        responses: [
            new OA\Response(response: 201, description: 'Заявка отправлена', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/CompanyVerificationRequest')])),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
        ])]
    public function verificationManual() {}
}
