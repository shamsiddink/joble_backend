<?php

namespace App\Admin;

use App\Models\Application;
use App\Models\Bank;
use App\Models\BankRequest;
use App\Models\Category;
use App\Models\City;
use App\Models\Company;
use App\Models\CompanyInvitation;
use App\Models\CompanyMember;
use App\Models\CompanyVerification;
use App\Models\Offer;
use App\Models\PricingPlan;
use App\Models\Region;
use App\Models\Resume;
use App\Models\Skill;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use App\Models\VerifiedEmailDomain;

/** Все разделы админки в одном месте: список, поля формы и доступные действия. */
class AdminRegistry
{
    /** @return array<string, AdminResource> */
    public static function all(): array
    {
        $resources = [
            new AdminResource(
                key: 'banks',
                title: 'Банки',
                model: Bank::class,
                columns: ['logo_preview' => '', 'name' => 'Короткое имя', 'full_name' => 'Полное название', 'slug' => 'Slug', 'offers_count' => 'Вакансий', 'is_active' => 'Активен'],
                fields: [
                    ['name' => 'slug', 'label' => 'Slug', 'type' => 'text', 'required' => true],
                    ['name' => 'name', 'label' => 'Короткое имя (лента)', 'type' => 'text', 'required' => true],
                    ['name' => 'full_name', 'label' => 'Полное название', 'type' => 'text', 'required' => true],
                    ['name' => 'logo', 'label' => 'Файл знака во фронте (public/banks)', 'type' => 'text'],
                    ['name' => 'logo_file_id', 'label' => 'Логотип', 'type' => 'file', 'accept' => 'image/*'],
                    ['name' => 'color', 'label' => 'Фирменный цвет', 'type' => 'color', 'required' => true],
                    ['name' => 'keywords', 'label' => 'Ключевые слова (через запятую)', 'type' => 'list'],
                    ['name' => 'website', 'label' => 'Сайт', 'type' => 'text'],
                    ['name' => 'license_number', 'label' => 'Номер лицензии', 'type' => 'text'],
                    ['name' => 'founded_year', 'label' => 'Год основания', 'type' => 'number'],
                    ['name' => 'employees_range', 'label' => 'Сотрудников', 'type' => 'select', 'options' => ['' => '—', '1-100' => '1-100', '101-500' => '101-500', '501-1000' => '501-1000', '1001-5000' => '1001-5000', '5000+' => '5000+']],
                    ['name' => 'hq_city_id', 'label' => 'Головной офис', 'type' => 'relation', 'relation' => City::class, 'labelField' => 'name'],
                    ['name' => 'description', 'label' => 'Описание', 'type' => 'textarea'],
                    ['name' => 'compact', 'label' => 'Плотный знак (рисовать мельче)', 'type' => 'boolean'],
                    ['name' => 'placeholder', 'label' => 'Временная монограмма', 'type' => 'boolean'],
                    ['name' => 'is_active', 'label' => 'Показывать в ленте', 'type' => 'boolean'],
                    ['name' => 'sort', 'label' => 'Порядок', 'type' => 'number'],
                ],
                searchable: ['name', 'full_name', 'slug'],
                canCreate: true,
                canDelete: true,
                orderBy: 'sort',
                orderDirection: 'asc',
            ),
            new AdminResource(
                key: 'companies',
                title: 'Компании',
                model: Company::class,
                columns: ['logo_preview' => '', 'name' => 'Компания', 'slug' => 'Slug', 'bank' => 'Банк', 'status' => 'Статус', 'verified_at' => 'Проверена', 'team_size' => 'Команда', 'offers_count' => 'Вакансий'],
                fields: [
                    ['name' => 'name', 'label' => 'Название', 'type' => 'text', 'required' => true],
                    ['name' => 'slug', 'label' => 'Slug', 'type' => 'text', 'required' => true],
                    ['name' => 'legal_name', 'label' => 'Юридическое название', 'type' => 'text'],
                    ['name' => 'tin', 'label' => 'СТИР (ИНН)', 'type' => 'text'],
                    ['name' => 'bank_id', 'label' => 'Банк', 'type' => 'relation', 'relation' => Bank::class, 'labelField' => 'full_name'],
                    ['name' => 'logo_file_id', 'label' => 'Логотип', 'type' => 'file', 'accept' => 'image/*'],
                    ['name' => 'website', 'label' => 'Сайт', 'type' => 'text'],
                    ['name' => 'size_range', 'label' => 'Размер', 'type' => 'select', 'options' => ['' => '—', '1-10' => '1-10', '11-50' => '11-50', '51-200' => '51-200', '201-1000' => '201-1000', '1000+' => '1000+']],
                    ['name' => 'description', 'label' => 'Описание', 'type' => 'textarea'],
                    ['name' => 'status', 'label' => 'Статус', 'type' => 'select', 'options' => ['pending' => 'На проверке', 'active' => 'Активна', 'blocked' => 'Заблокирована']],
                    ['name' => 'seats_limit', 'label' => 'Мест в команде (участники + ожидающие приглашения)', 'type' => 'number', 'required' => true],
                ],
                searchable: ['name', 'slug', 'tin'],
                actions: ['verify' => 'Подтвердить', 'block' => 'Заблокировать'],
                canCreate: true,
                canDelete: true,
                with: ['bank'],
            ),
            // Банк подключает администратор: приглашает владельца, тот — сотрудников (App\Services\TeamInvitations)
            new AdminResource(
                key: 'company-invitations',
                title: 'Приглашения в команды',
                model: CompanyInvitation::class,
                columns: ['company' => 'Банк', 'email' => 'Почта', 'role_label' => 'Роль', 'status' => 'Статус', 'inviter_name' => 'Кто пригласил', 'created_at' => 'Отправлено', 'expires_at' => 'Действует до'],
                fields: [
                    ['name' => 'company_id', 'label' => 'Банк (компания)', 'type' => 'relation', 'relation' => Company::class, 'labelField' => 'name', 'required' => true],
                    ['name' => 'email', 'label' => 'Рабочая почта сотрудника банка — на неё уйдёт ссылка', 'type' => 'text', 'required' => true],
                    ['name' => 'role', 'label' => 'Роль', 'type' => 'select', 'required' => true, 'options' => ['owner' => 'Владелец — управляет банком и приглашает сотрудников', 'admin' => 'Администратор банка', 'recruiter' => 'Рекрутер']],
                ],
                searchable: ['email'],
                actions: ['revoke' => 'Отозвать'],
                canCreate: true,
                canEdit: false,
                with: ['company', 'inviter'],
            ),
            // Кто сейчас в команде каждого банка: сменить роль («Править») или убрать человека («Удалить» в форме)
            new AdminResource(
                key: 'company-members',
                title: 'Команды банков',
                model: CompanyMember::class,
                columns: ['company' => 'Банк', 'member_name' => 'Сотрудник', 'email' => 'Почта', 'role_label' => 'Роль', 'created_at' => 'В команде с', 'last_login' => 'Последний вход'],
                fields: [
                    ['name' => 'role', 'label' => 'Роль в команде банка', 'type' => 'select', 'required' => true, 'options' => CompanyMember::ROLE_LABELS],
                ],
                // Поиск идёт по имени и почте сотрудника и по названию банка (ResourceController::index)
                searchable: ['сотрудник', 'почта', 'банк'],
                canDelete: true,
                with: ['company', 'user'],
                filters: ['company_id' => 'company_id'],
            ),
            new AdminResource(
                key: 'bank-requests',
                title: 'Заявки на подключение',
                model: BankRequest::class,
                columns: ['organization' => 'Организация', 'contact' => 'Контакт', 'email' => 'Почта', 'phone' => 'Телефон', 'status' => 'Статус', 'created_at' => 'Подана'],
                fields: [
                    ['name' => 'note', 'label' => 'Комментарий из заявки', 'type' => 'textarea'],
                    ['name' => 'status', 'label' => 'Статус', 'type' => 'select', 'options' => BankRequest::STATUS_LABELS],
                    ['name' => 'admin_note', 'label' => 'Заметка администратора (кому звонили, что решили)', 'type' => 'textarea'],
                ],
                searchable: ['organization', 'contact_name', 'email', 'phone'],
                canDelete: true,
                filters: ['status' => 'status'],
            ),
            new AdminResource(
                key: 'company-verifications',
                title: 'Проверка банков',
                model: CompanyVerification::class,
                columns: ['company' => 'Компания', 'method_label' => 'Способ', 'status' => 'Статус', 'contact' => 'Почта или контакт HR', 'has_document' => 'Файл', 'created_at' => 'Подана'],
                fields: [
                    ['name' => 'note', 'label' => 'Комментарий работодателя к заявке', 'type' => 'textarea'],
                    // Модератор пишет причину отказа здесь, затем нажимает «Отклонить» в списке — работодатель её увидит
                    ['name' => 'review_note', 'label' => 'Комментарий модератора (причину отказа увидит работодатель)', 'type' => 'textarea'],
                ],
                searchable: ['email', 'email_domain', 'contact_name', 'contact_phone'],
                actions: ['approve' => 'Подтвердить', 'reject' => 'Отклонить', 'document' => 'Файл'],
                with: ['company'],
                filters: ['status' => 'status'],
            ),
            new AdminResource(
                key: 'verified-domains',
                title: 'Домены банков',
                model: VerifiedEmailDomain::class,
                columns: ['domain' => 'Почтовый домен', 'bank_slug' => 'Банк (slug)', 'created_at' => 'Добавлен'],
                fields: [
                    ['name' => 'bank_slug', 'label' => 'Банк', 'type' => 'select', 'required' => true, 'options' => self::bankOptions()],
                    ['name' => 'domain', 'label' => 'Официальный почтовый домен банка (например, kapitalbank.uz) — код с него подтверждает банк сразу', 'type' => 'text', 'required' => true],
                ],
                searchable: ['domain', 'bank_slug'],
                canCreate: true,
                canDelete: true,
                orderBy: 'bank_slug',
                orderDirection: 'asc',
            ),
            new AdminResource(
                key: 'offers',
                title: 'Вакансии',
                model: Offer::class,
                columns: ['title' => 'Вакансия', 'company' => 'Компания', 'bank' => 'Банк', 'status' => 'Статус', 'applications_count' => 'Откликов', 'views_count' => 'Просмотров', 'published_at' => 'Опубликована'],
                fields: [
                    ['name' => 'title', 'label' => 'Название', 'type' => 'text', 'required' => true],
                    ['name' => 'company_id', 'label' => 'Компания', 'type' => 'relation', 'relation' => Company::class, 'labelField' => 'name'],
                    ['name' => 'bank_id', 'label' => 'Банк', 'type' => 'relation', 'relation' => Bank::class, 'labelField' => 'full_name'],
                    ['name' => 'category_id', 'label' => 'Категория', 'type' => 'relation', 'relation' => Category::class, 'labelField' => 'slug'],
                    ['name' => 'experience_level', 'label' => 'Уровень', 'type' => 'select', 'options' => ['intern' => 'Стажёр', 'junior' => 'Junior', 'mid' => 'Middle', 'senior' => 'Senior', 'lead' => 'Lead', 'manager' => 'Manager']],
                    ['name' => 'work_mode', 'label' => 'Формат', 'type' => 'select', 'options' => ['office' => 'Офис', 'hybrid' => 'Гибрид', 'remote' => 'Удалённо']],
                    ['name' => 'work_type', 'label' => 'Занятость', 'type' => 'select', 'options' => ['full_time' => 'Полная', 'part_time' => 'Частичная', 'practice' => 'Практика', 'freelance' => 'Фриланс']],
                    ['name' => 'description', 'label' => 'Описание (markdown)', 'type' => 'textarea', 'rows' => 10],
                    ['name' => 'responsibilities', 'label' => 'Обязанности', 'type' => 'textarea'],
                    ['name' => 'requirements', 'label' => 'Требования', 'type' => 'textarea'],
                    ['name' => 'rejection_reason', 'label' => 'Причина отклонения', 'type' => 'text'],
                    ['name' => 'expires_at', 'label' => 'Снять с публикации', 'type' => 'datetime'],
                    // Продвижение: «в топе» поднимает вакансию в начало ленты, спецпредложение выделяет её
                    // в карточке и в карусели над лентой. Оба действуют до одной даты — «В топе до»
                    ['name' => 'featured_until', 'label' => 'В топе до (и спецпредложение до)', 'type' => 'datetime'],
                    ['name' => 'promotion_kind', 'label' => 'Спецпредложение', 'type' => 'select', 'options' => ['' => 'Нет', 'special' => 'Спецпредложение банка', 'hot' => 'Срочный найм']],
                    ['name' => 'promotion_label', 'label' => 'Своя подпись бейджа (необязательно, до 40 символов)', 'type' => 'text'],
                    ['name' => 'promotion_perks', 'label' => 'Выгоды через запятую (Бонус при выходе, ДМС для семьи)', 'type' => 'list'],
                    // Контакт рекрутера: телефон и Telegram модель сама приводит к +998XXXXXXXXX и имени без @
                    ['name' => 'recruiter_name', 'label' => 'Рекрутер: имя', 'type' => 'text'],
                    ['name' => 'recruiter_phone', 'label' => 'Рекрутер: телефон', 'type' => 'text'],
                    ['name' => 'recruiter_telegram', 'label' => 'Рекрутер: Telegram', 'type' => 'text'],
                    ['name' => 'contact_visibility', 'label' => 'Кому показывать контакт', 'type' => 'select', 'options' => ['applicants' => 'Откликнувшимся', 'public' => 'Всем', 'hidden' => 'Никому (только банку)']],
                ],
                searchable: ['title', 'slug'],
                actions: ['approve' => 'Опубликовать', 'reject' => 'Отклонить', 'pause' => 'Приостановить', 'close' => 'Закрыть'],
                canDelete: true,
                with: ['company', 'bank'],
                filters: ['status' => 'status', 'bank_id' => 'bank_id'],
            ),
            new AdminResource(
                key: 'users',
                title: 'Пользователи',
                model: User::class,
                columns: ['full_name' => 'Имя', 'email' => 'Почта', 'phone' => 'Телефон', 'is_admin' => 'Админ', 'is_blocked' => 'Заблокирован', 'created_at' => 'Регистрация'],
                fields: [
                    ['name' => 'full_name', 'label' => 'Имя', 'type' => 'text', 'required' => true],
                    ['name' => 'email', 'label' => 'Почта', 'type' => 'text', 'required' => true],
                    ['name' => 'phone', 'label' => 'Телефон', 'type' => 'text'],
                    ['name' => 'locale', 'label' => 'Язык', 'type' => 'select', 'options' => ['uz' => 'uz', 'ru' => 'ru', 'en' => 'en']],
                    ['name' => 'is_admin', 'label' => 'Администратор', 'type' => 'boolean'],
                    ['name' => 'is_blocked', 'label' => 'Заблокирован', 'type' => 'boolean'],
                ],
                searchable: ['full_name', 'email'],
                filters: ['is_admin' => 'is_admin', 'is_blocked' => 'is_blocked'],
            ),
            new AdminResource(
                key: 'categories',
                title: 'Категории',
                model: Category::class,
                columns: ['slug' => 'Slug', 'name_ru' => 'Название', 'icon' => 'Иконка', 'sort' => 'Порядок', 'is_active' => 'Активна'],
                fields: [
                    ['name' => 'slug', 'label' => 'Slug', 'type' => 'text', 'required' => true],
                    ['name' => 'name', 'label' => 'Название (uz / ru / en)', 'type' => 'translations'],
                    ['name' => 'icon', 'label' => 'Иконка lucide', 'type' => 'text'],
                    ['name' => 'color_from', 'label' => 'Градиент от', 'type' => 'color'],
                    ['name' => 'color_to', 'label' => 'Градиент до', 'type' => 'color'],
                    ['name' => 'is_new', 'label' => 'Метка «новая»', 'type' => 'boolean'],
                    ['name' => 'is_active', 'label' => 'Активна', 'type' => 'boolean'],
                    ['name' => 'sort', 'label' => 'Порядок', 'type' => 'number'],
                ],
                searchable: ['slug', 'name'],
                canCreate: true,
                canDelete: true,
                orderBy: 'sort',
                orderDirection: 'asc',
            ),
            new AdminResource(
                key: 'skills',
                title: 'Навыки',
                model: Skill::class,
                columns: ['name' => 'Навык', 'slug' => 'Slug', 'category' => 'Категория'],
                fields: [
                    ['name' => 'name', 'label' => 'Название', 'type' => 'text', 'required' => true],
                    ['name' => 'slug', 'label' => 'Slug', 'type' => 'text', 'required' => true],
                    ['name' => 'category_id', 'label' => 'Категория', 'type' => 'relation', 'relation' => Category::class, 'labelField' => 'slug'],
                ],
                searchable: ['name', 'slug'],
                canCreate: true,
                canDelete: true,
                orderBy: 'name',
                orderDirection: 'asc',
                with: ['category'],
            ),
            new AdminResource(
                key: 'cities',
                title: 'Города',
                model: City::class,
                columns: ['name_ru' => 'Город', 'slug' => 'Slug', 'region' => 'Регион', 'lat' => 'Широта', 'lng' => 'Долгота'],
                fields: [
                    ['name' => 'slug', 'label' => 'Slug', 'type' => 'text', 'required' => true],
                    ['name' => 'name', 'label' => 'Название (uz / ru / en)', 'type' => 'translations'],
                    ['name' => 'region_id', 'label' => 'Регион', 'type' => 'relation', 'relation' => Region::class, 'labelField' => 'code'],
                    ['name' => 'lat', 'label' => 'Широта', 'type' => 'text'],
                    ['name' => 'lng', 'label' => 'Долгота', 'type' => 'text'],
                    ['name' => 'is_popular', 'label' => 'Популярный', 'type' => 'boolean'],
                    ['name' => 'sort', 'label' => 'Порядок', 'type' => 'number'],
                ],
                searchable: ['slug', 'name'],
                canCreate: true,
                canDelete: true,
                orderBy: 'sort',
                orderDirection: 'asc',
                with: ['region'],
            ),
            new AdminResource(
                key: 'plans',
                title: 'Тарифы размещения',
                model: PricingPlan::class,
                columns: ['code' => 'Код', 'name_ru' => 'Название', 'price_uzs' => 'Цена, сум', 'duration_days' => 'Дней', 'is_active' => 'Активен'],
                fields: [
                    ['name' => 'code', 'label' => 'Код', 'type' => 'text', 'required' => true],
                    ['name' => 'name', 'label' => 'Название (uz / ru / en)', 'type' => 'translations'],
                    ['name' => 'price_uzs', 'label' => 'Цена, сум', 'type' => 'number'],
                    ['name' => 'duration_days', 'label' => 'Срок, дней', 'type' => 'number'],
                    ['name' => 'is_active', 'label' => 'Активен', 'type' => 'boolean'],
                ],
                searchable: ['code', 'name'],
                canCreate: true,
                canDelete: true,
            ),
            new AdminResource(
                key: 'resumes',
                title: 'Резюме',
                model: Resume::class,
                columns: ['title' => 'Должность', 'user' => 'Кандидат', 'status' => 'Статус', 'visibility' => 'Видимость', 'views_count' => 'Просмотров', 'published_at' => 'Опубликовано'],
                fields: [
                    ['name' => 'status', 'label' => 'Статус', 'type' => 'select', 'options' => ['draft' => 'Черновик', 'published' => 'Опубликовано', 'hidden' => 'Скрыто']],
                    ['name' => 'visibility', 'label' => 'Видимость', 'type' => 'select', 'options' => ['public' => 'Всем', 'employers' => 'Работодателям', 'link' => 'По ссылке']],
                ],
                searchable: ['title'],
                canDelete: true,
                with: ['user'],
                filters: ['status' => 'status'],
            ),
            new AdminResource(
                key: 'applications',
                title: 'Отклики',
                model: Application::class,
                columns: ['full_name' => 'Кандидат', 'email' => 'Почта', 'offer' => 'Вакансия', 'status' => 'Статус', 'created_at' => 'Дата'],
                searchable: ['full_name', 'email'],
                canEdit: false,
                with: ['offer'],
                filters: ['status' => 'status'],
            ),
            new AdminResource(
                key: 'subscriptions',
                title: 'Подписки',
                model: Subscription::class,
                columns: ['public_id' => 'ID', 'tenant' => 'Пространство', 'plan' => 'Тариф', 'billing_period' => 'Период', 'price' => 'Цена', 'status' => 'Статус', 'current_period_end' => 'До'],
                fields: [
                    ['name' => 'status', 'label' => 'Статус', 'type' => 'select', 'options' => ['active' => 'Активна', 'pending_payment' => 'Ждёт оплаты', 'past_due' => 'Просрочена', 'cancelled' => 'Отменена', 'expired' => 'Истекла']],
                    ['name' => 'auto_renew', 'label' => 'Автопродление', 'type' => 'boolean'],
                    ['name' => 'current_period_end', 'label' => 'Конец периода', 'type' => 'datetime'],
                ],
                searchable: ['public_id', 'plan'],
                with: ['tenant'],
                filters: ['status' => 'status'],
            ),
            new AdminResource(
                key: 'tenants',
                title: 'Рабочие пространства',
                model: Tenant::class,
                columns: ['name' => 'Название', 'slug' => 'Slug', 'status' => 'Статус', 'created_at' => 'Создано'],
                fields: [
                    ['name' => 'name', 'label' => 'Название', 'type' => 'text', 'required' => true],
                    ['name' => 'slug', 'label' => 'Slug (поддомен)', 'type' => 'text', 'required' => true],
                    ['name' => 'status', 'label' => 'Статус', 'type' => 'select', 'options' => ['active' => 'Активно', 'suspended' => 'Приостановлено']],
                ],
                searchable: ['name', 'slug'],
                canCreate: true,
                canDelete: true,
            ),
        ];

        return collect($resources)->keyBy(fn (AdminResource $resource) => $resource->key)->all();
    }

    /** @var array<string, string>|null */
    private static ?array $bankOptions = null;

    /** Банки для выбора в «Доменах банков»: slug => название (читаем один раз за запрос) */
    private static function bankOptions(): array
    {
        return self::$bankOptions ??= Bank::query()->orderBy('sort')->pluck('full_name', 'slug')->all();
    }

    public static function find(string $key): AdminResource
    {
        return self::all()[$key] ?? abort(404);
    }
}
