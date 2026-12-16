<?php

namespace App\OpenApi\Schemas;

use OpenApi\Attributes as OA;

// ---------- Админ-панель сайта (/admin на фронтенде) ----------
#[OA\Schema(schema: 'PageMeta', properties: [
    new OA\Property(property: 'total', type: 'integer', example: 26),
    new OA\Property(property: 'current_page', type: 'integer', example: 1),
    new OA\Property(property: 'last_page', type: 'integer', example: 2),
])]
#[OA\Schema(schema: 'AdminStats', description: 'Счётчики «Обзора» и бейджей меню', properties: [
    new OA\Property(property: 'offers_moderation', type: 'integer', description: 'Вакансий ждут модерации'),
    new OA\Property(property: 'offers_published', type: 'integer'),
    new OA\Property(property: 'verifications_pending', type: 'integer', description: 'Заявок на проверку банка ждут решения'),
    new OA\Property(property: 'reports_open', type: 'integer', description: 'Открытых жалоб'),
    new OA\Property(property: 'bank_requests_new', type: 'integer', description: 'Новых заявок банков на подключение'),
    new OA\Property(property: 'invitations_pending', type: 'integer', description: 'Неистёкших приглашений в команды'),
    new OA\Property(property: 'companies_total', type: 'integer'),
    new OA\Property(property: 'companies_verified', type: 'integer'),
    new OA\Property(property: 'companies_blocked', type: 'integer'),
    new OA\Property(property: 'users_total', type: 'integer'),
    new OA\Property(property: 'users_new_7d', type: 'integer'),
    new OA\Property(property: 'users_blocked', type: 'integer'),
])]
#[OA\Schema(schema: 'AdminCompany', description: 'Компания для админки: профиль банка + размер команды и вакансии', allOf: [
    new OA\Schema(ref: '#/components/schemas/Company'),
    new OA\Schema(properties: [
        new OA\Property(property: 'legal_name', type: 'string', nullable: true),
        new OA\Property(property: 'tin', type: 'string', nullable: true),
        new OA\Property(property: 'status', type: 'string', enum: ['pending', 'active', 'blocked']),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
        new OA\Property(property: 'members_count', type: 'integer'),
        new OA\Property(property: 'offers_count', type: 'integer'),
        new OA\Property(property: 'active_offers_count', type: 'integer'),
    ]),
])]
#[OA\Schema(schema: 'AdminCompanyDetail', properties: [
    new OA\Property(property: 'data', ref: '#/components/schemas/AdminCompany'),
    new OA\Property(property: 'meta', properties: [
        new OA\Property(property: 'verified_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'members', type: 'array', items: new OA\Items(properties: [
            new OA\Property(property: 'id', type: 'integer', description: 'id пользователя'),
            new OA\Property(property: 'full_name', type: 'string', nullable: true),
            new OA\Property(property: 'email', type: 'string', nullable: true),
            new OA\Property(property: 'phone', type: 'string', nullable: true),
            new OA\Property(property: 'role', type: 'string', enum: ['owner', 'admin', 'recruiter']),
            new OA\Property(property: 'added_at', type: 'string', format: 'date-time', nullable: true),
            new OA\Property(property: 'is_blocked', type: 'boolean'),
        ])),
        new OA\Property(property: 'offers', type: 'array', description: 'Последние 50 вакансий', items: new OA\Items(properties: [
            new OA\Property(property: 'id', type: 'string', format: 'uuid'),
            new OA\Property(property: 'title', type: 'string'),
            new OA\Property(property: 'status', type: 'string'),
            new OA\Property(property: 'published_at', type: 'string', format: 'date-time', nullable: true),
            new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true),
        ])),
        new OA\Property(property: 'invites', type: 'integer', description: 'Неистёкших приглашений в команду'),
        new OA\Property(property: 'seats', ref: '#/components/schemas/TeamSeats'),
        new OA\Property(property: 'verifications', type: 'array', description: 'Последние 20 заявок на проверку', items: new OA\Items(properties: [
            new OA\Property(property: 'id', type: 'integer'),
            new OA\Property(property: 'method', type: 'string', enum: ['corporate_email', 'manual']),
            new OA\Property(property: 'status', type: 'string', enum: ['pending_code', 'pending_review', 'approved', 'rejected']),
            new OA\Property(property: 'email', type: 'string', nullable: true),
            new OA\Property(property: 'contact_name', type: 'string', nullable: true),
            new OA\Property(property: 'contact_phone', type: 'string', nullable: true),
            new OA\Property(property: 'note', type: 'string', nullable: true),
            new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true),
            new OA\Property(property: 'reviewed_at', type: 'string', format: 'date-time', nullable: true),
        ])),
    ], type: 'object'),
])]
#[OA\Schema(schema: 'AdminOfferDetail', properties: [
    new OA\Property(property: 'data', ref: '#/components/schemas/Offer'),
    new OA\Property(property: 'meta', properties: [
        new OA\Property(property: 'status', type: 'string', enum: ['draft', 'moderation', 'published', 'paused', 'closed', 'expired', 'rejected']),
        new OA\Property(property: 'rejection_reason', type: 'string', nullable: true),
        new OA\Property(property: 'reports_open', type: 'integer'),
        new OA\Property(property: 'company', properties: [
            new OA\Property(property: 'id', type: 'integer'),
            new OA\Property(property: 'status', type: 'string', nullable: true),
            new OA\Property(property: 'is_verified', type: 'boolean'),
        ], type: 'object'),
        new OA\Property(property: 'author', nullable: true, properties: [
            new OA\Property(property: 'id', type: 'integer'),
            new OA\Property(property: 'full_name', type: 'string', nullable: true),
            new OA\Property(property: 'email', type: 'string', nullable: true),
            new OA\Property(property: 'phone', type: 'string', nullable: true),
        ], type: 'object'),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'record_id', type: 'integer', description: 'Числовой id — для /admin/resources/offers/{id}'),
    ], type: 'object'),
])]
#[OA\Schema(schema: 'AdminUser', properties: [
    new OA\Property(property: 'id', type: 'integer'),
    new OA\Property(property: 'full_name', type: 'string', nullable: true),
    new OA\Property(property: 'email', type: 'string', nullable: true),
    new OA\Property(property: 'phone', type: 'string', nullable: true),
    new OA\Property(property: 'is_admin', type: 'boolean'),
    new OA\Property(property: 'is_blocked', type: 'boolean'),
    new OA\Property(property: 'companies', type: 'array', items: new OA\Items(properties: [
        new OA\Property(property: 'id', type: 'integer'),
        new OA\Property(property: 'name', type: 'string'),
    ])),
    new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true),
    new OA\Property(property: 'last_login_at', type: 'string', format: 'date-time', nullable: true),
])]
#[OA\Schema(schema: 'OfferReport', description: 'Жалоба на вакансию', properties: [
    new OA\Property(property: 'id', type: 'integer'),
    new OA\Property(property: 'reason', type: 'string', enum: ['fake', 'asks_money', 'personal_data', 'spam', 'other']),
    new OA\Property(property: 'comment', type: 'string', nullable: true),
    new OA\Property(property: 'status', type: 'string', enum: ['open', 'dismissed', 'actioned']),
    new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true),
    new OA\Property(property: 'resolved_at', type: 'string', format: 'date-time', nullable: true),
    new OA\Property(property: 'resolution_note', type: 'string', nullable: true),
    new OA\Property(property: 'reporter', nullable: true, properties: [
        new OA\Property(property: 'id', type: 'integer'),
        new OA\Property(property: 'full_name', type: 'string', nullable: true),
    ], type: 'object'),
    new OA\Property(property: 'offer', nullable: true, properties: [
        new OA\Property(property: 'id', type: 'string', format: 'uuid'),
        new OA\Property(property: 'title', type: 'string'),
        new OA\Property(property: 'status', type: 'string'),
        new OA\Property(property: 'company', properties: [
            new OA\Property(property: 'id', type: 'integer'),
            new OA\Property(property: 'name', type: 'string', nullable: true),
        ], type: 'object'),
        new OA\Property(property: 'reports_total', type: 'integer', description: 'Всего жалоб на эту вакансию'),
    ], type: 'object'),
])]
#[OA\Schema(schema: 'AdminVerification', description: 'Заявка на проверку банка в очереди администратора', allOf: [
    new OA\Schema(ref: '#/components/schemas/CompanyVerificationRequest'),
    new OA\Schema(properties: [
        new OA\Property(property: 'company', properties: [
            new OA\Property(property: 'id', type: 'integer'),
            new OA\Property(property: 'name', type: 'string'),
            new OA\Property(property: 'slug', type: 'string'),
        ], type: 'object'),
        new OA\Property(property: 'requested_by', properties: [
            new OA\Property(property: 'name', type: 'string', nullable: true),
            new OA\Property(property: 'email', type: 'string', nullable: true),
        ], type: 'object'),
        new OA\Property(property: 'document_url', type: 'string', format: 'uri', nullable: true,
            description: 'Подписанная ссылка на документ, живёт 30 минут; открывается без токена'),
    ]),
])]
#[OA\Schema(schema: 'VerifiedDomain', properties: [
    new OA\Property(property: 'id', type: 'integer'),
    new OA\Property(property: 'bank_slug', type: 'string', example: 'kapital', description: 'slug банка из справочника banks'),
    new OA\Property(property: 'domain', type: 'string', example: 'kapitalbank.uz'),
])]
#[OA\Schema(schema: 'AdminBankRequest', description: 'Заявка банка на подключение', properties: [
    new OA\Property(property: 'id', type: 'integer'),
    new OA\Property(property: 'bank_key', type: 'string', nullable: true, example: 'kapital'),
    new OA\Property(property: 'bank_name', type: 'string', nullable: true),
    new OA\Property(property: 'organization', type: 'string'),
    new OA\Property(property: 'contact_name', type: 'string'),
    new OA\Property(property: 'position', type: 'string', nullable: true),
    new OA\Property(property: 'email', type: 'string'),
    new OA\Property(property: 'phone', type: 'string'),
    new OA\Property(property: 'note', type: 'string', nullable: true),
    new OA\Property(property: 'status', type: 'string', enum: ['new', 'in_progress', 'connected', 'rejected']),
    new OA\Property(property: 'admin_note', type: 'string', nullable: true),
    new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
    new OA\Property(property: 'company', nullable: true, description: 'Карточка этого банка на площадке, если уже есть', properties: [
        new OA\Property(property: 'id', type: 'integer'),
        new OA\Property(property: 'name', type: 'string'),
        new OA\Property(property: 'is_verified', type: 'boolean'),
        new OA\Property(property: 'members_count', type: 'integer'),
    ], type: 'object'),
])]
#[OA\Schema(schema: 'AdminInvitation', properties: [
    new OA\Property(property: 'id', type: 'integer'),
    new OA\Property(property: 'email', type: 'string'),
    new OA\Property(property: 'role', type: 'string', enum: ['owner', 'admin', 'recruiter']),
    new OA\Property(property: 'status', type: 'string', enum: ['pending', 'accepted', 'revoked', 'expired']),
    new OA\Property(property: 'company', nullable: true, properties: [
        new OA\Property(property: 'id', type: 'integer'),
        new OA\Property(property: 'name', type: 'string'),
        new OA\Property(property: 'bank_key', type: 'string', nullable: true),
    ], type: 'object'),
    new OA\Property(property: 'invited_by', nullable: true, properties: [
        new OA\Property(property: 'name', type: 'string', nullable: true),
        new OA\Property(property: 'email', type: 'string', nullable: true),
    ], type: 'object'),
    new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
    new OA\Property(property: 'expires_at', type: 'string', format: 'date-time'),
    new OA\Property(property: 'accepted_at', type: 'string', format: 'date-time', nullable: true),
])]
#[OA\Schema(schema: 'AdminMember', description: 'Участник команды банка', properties: [
    new OA\Property(property: 'id', type: 'integer', description: 'id записи company_members'),
    new OA\Property(property: 'role', type: 'string', enum: ['owner', 'admin', 'recruiter']),
    new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true),
    new OA\Property(property: 'company', properties: [
        new OA\Property(property: 'id', type: 'integer'),
        new OA\Property(property: 'name', type: 'string'),
        new OA\Property(property: 'bank_key', type: 'string', nullable: true),
        new OA\Property(property: 'is_verified', type: 'boolean'),
    ], type: 'object'),
    new OA\Property(property: 'user', properties: [
        new OA\Property(property: 'id', type: 'integer'),
        new OA\Property(property: 'full_name', type: 'string', nullable: true),
        new OA\Property(property: 'email', type: 'string'),
        new OA\Property(property: 'phone', type: 'string', nullable: true),
        new OA\Property(property: 'is_blocked', type: 'boolean'),
        new OA\Property(property: 'last_login_at', type: 'string', format: 'date-time', nullable: true),
    ], type: 'object'),
])]
class AdminSchemas {}
