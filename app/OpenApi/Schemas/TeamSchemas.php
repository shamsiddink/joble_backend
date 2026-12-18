<?php

namespace App\OpenApi\Schemas;

use OpenApi\Attributes as OA;

// ---------- Подключение банка, команда и приглашения ----------
#[OA\Schema(schema: 'ErrorWithCode', required: ['message'], properties: [
    new OA\Property(property: 'message', type: 'string', example: 'Раздел доступен только сотрудникам подтверждённого банка.'),
    new OA\Property(property: 'code', type: 'string', nullable: true, description: 'Машинный код причины — по нему фронтенд выбирает экран',
        enum: ['no_bank', 'bank_not_verified', 'invite_only', 'login_required']),
])]
#[OA\Schema(schema: 'TeamSeats', description: 'Места в команде банка: участники и ожидающие приглашения', properties: [
    new OA\Property(property: 'limit', type: 'integer', example: 5, description: 'Лимит задаёт администратор площадки'),
    new OA\Property(property: 'used', type: 'integer', example: 3),
    new OA\Property(property: 'members', type: 'integer', example: 2),
    new OA\Property(property: 'pending', type: 'integer', example: 1),
])]
#[OA\Schema(schema: 'TeamInvitation', properties: [
    new OA\Property(property: 'id', type: 'integer', example: 12),
    new OA\Property(property: 'email', type: 'string', format: 'email', example: 'hr@kapitalbank.uz'),
    new OA\Property(property: 'role', type: 'string', enum: ['owner', 'admin', 'recruiter']),
    new OA\Property(property: 'status', type: 'string', enum: ['pending']),
    new OA\Property(property: 'invited_by', type: 'string', nullable: true, example: 'Aziza Karimova'),
    new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
    new OA\Property(property: 'expires_at', type: 'string', format: 'date-time'),
])]
#[OA\Schema(schema: 'TeamInvitationList', properties: [
    new OA\Property(property: 'data', type: 'array', description: 'Приглашения, которые ещё ждут ответа', items: new OA\Items(ref: '#/components/schemas/TeamInvitation')),
    new OA\Property(property: 'meta', properties: [
        new OA\Property(property: 'seats', ref: '#/components/schemas/TeamSeats'),
        new OA\Property(property: 'domains', type: 'array', items: new OA\Items(type: 'string', example: 'kapitalbank.uz'),
            description: 'Официальные почтовые домены банка: приглашать можно только на них. Пусто — домен ещё не задан администратором площадки'),
    ], type: 'object'),
])]
#[OA\Schema(schema: 'InvitationPreview', description: 'Приглашение по токену из письма', properties: [
    new OA\Property(property: 'status', type: 'string', enum: ['pending', 'accepted', 'revoked', 'expired']),
    new OA\Property(property: 'email', type: 'string', format: 'email', description: 'На эту почту отправлено приглашение; принять можно только аккаунтом с ней'),
    new OA\Property(property: 'role', type: 'string', enum: ['owner', 'admin', 'recruiter']),
    new OA\Property(property: 'expires_at', type: 'string', format: 'date-time'),
    new OA\Property(property: 'company', properties: [
        new OA\Property(property: 'id', type: 'integer'),
        new OA\Property(property: 'name', type: 'string', example: 'Kapitalbank'),
        new OA\Property(property: 'slug', type: 'string', example: 'kapitalbank'),
        new OA\Property(property: 'bank_key', type: 'string', nullable: true, example: 'kapital'),
        new OA\Property(property: 'logo_url', type: 'string', format: 'uri', nullable: true),
    ], type: 'object'),
    new OA\Property(property: 'account_exists', type: 'boolean', description: 'true — аккаунт с этой почтой уже есть, нужно войти; false — создать аккаунт (имя и пароль)'),
])]
#[OA\Schema(schema: 'InvitationAccepted', properties: [
    new OA\Property(property: 'token', type: 'string', nullable: true, example: '1|pYk8bQ...', description: 'Токен входа — только когда по приглашению создан новый аккаунт'),
    new OA\Property(property: 'token_type', type: 'string', example: 'Bearer'),
    new OA\Property(property: 'user', ref: '#/components/schemas/User'),
    new OA\Property(property: 'company_id', type: 'integer'),
])]
#[OA\Schema(schema: 'CompanyVerificationRequest', description: 'Заявка на подтверждение банка', properties: [
    new OA\Property(property: 'id', type: 'integer'),
    new OA\Property(property: 'company_id', type: 'integer'),
    new OA\Property(property: 'method', type: 'string', enum: ['corporate_email', 'manual']),
    new OA\Property(property: 'status', type: 'string', enum: ['pending_code', 'pending_review', 'approved', 'rejected']),
    new OA\Property(property: 'email', type: 'string', format: 'email', nullable: true),
    new OA\Property(property: 'email_domain', type: 'string', nullable: true),
    new OA\Property(property: 'contact_name', type: 'string', nullable: true),
    new OA\Property(property: 'contact_phone', type: 'string', nullable: true),
    new OA\Property(property: 'has_document', type: 'boolean'),
    new OA\Property(property: 'note', type: 'string', nullable: true),
    new OA\Property(property: 'review_note', type: 'string', nullable: true, description: 'Комментарий модератора, например причина отказа'),
    new OA\Property(property: 'reviewed_at', type: 'string', format: 'date-time', nullable: true),
    new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
])]
#[OA\Schema(schema: 'CompanyVerificationState', properties: [
    new OA\Property(property: 'company_id', type: 'integer'),
    new OA\Property(property: 'is_verified', type: 'boolean'),
    new OA\Property(property: 'verified_at', type: 'string', format: 'date-time', nullable: true),
    new OA\Property(property: 'request', ref: '#/components/schemas/CompanyVerificationRequest', nullable: true, description: 'Последняя заявка, если была'),
])]
class TeamSchemas {}
