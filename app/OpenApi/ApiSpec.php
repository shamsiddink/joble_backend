<?php

namespace App\OpenApi;

use OpenApi\Attributes as OA;

#[OA\Info(
    version: '1.0.0',
    title: 'jobflow.uz API',
    description: <<<'MD'
REST API доски IT-вакансий jobflow.uz (Laravel 12, PostgreSQL + PostGIS).

**Авторизация.** `POST /auth/login` или `POST /auth/register` возвращают токен Sanctum.
Нажмите **Authorize** и вставьте токен — Swagger UI будет отправлять `Authorization: Bearer <token>`.

**Язык справочников** — заголовок `Accept-Language: uz | ru | en` или параметр `?lang=`.

**Валюта** — `?currency=UZS | USD | EUR` пересчитывает зарплаты в ответе по последнему курсу ЦБ РУз.

**Ошибки** — JSON `{"message": "...", "errors": {...}}`; 401 — нет/неверный токен, 403 — нет прав,
404 — не найдено, 409 — действие недопустимо в текущем статусе, 422 — ошибка валидации, 429 — лимит запросов.

Демо-пользователи (после `db:seed`, пароль `password`): `admin@jobflow.uz`, `employer@jobflow.uz`, `candidate@jobflow.uz`.
MD
)]
#[OA\Server(url: L5_SWAGGER_CONST_HOST.'/api/v1', description: 'API v1')]
#[OA\SecurityScheme(securityScheme: 'bearerAuth', type: 'http', scheme: 'bearer', description: 'Токен из /auth/login')]
#[OA\Tag(name: 'Auth', description: 'Регистрация, вход, текущий пользователь')]
#[OA\Tag(name: 'Banks', description: 'Банки Узбекистана: лента направлений и профиль банка')]
#[OA\Tag(name: 'Dictionaries', description: 'Категории, регионы, навыки, валюты, тарифы')]
#[OA\Tag(name: 'Offers', description: 'Публичная лента вакансий, фасеты, карта, отклик')]
#[OA\Tag(name: 'Companies', description: 'Публичные страницы компаний')]
#[OA\Tag(name: 'Chat', description: 'Переписка работодателя и кандидата по отклику, уведомления браузера')]
#[OA\Tag(name: 'Candidate', description: 'Кабинет кандидата: профиль, закладки, отклики, подписки, уведомления')]
#[OA\Tag(name: 'Employer: companies', description: 'Компании работодателя и их участники')]
#[OA\Tag(name: 'Employer: team', description: 'Команда банка: приглашения сотрудников и подтверждение банка')]
#[OA\Tag(name: 'Bank connection', description: 'Подключение банка: заявка с сайта и приглашение по ссылке из письма')]
#[OA\Tag(name: 'Employer: offers', description: 'Вакансии работодателя: создание, правка, статусы, статистика')]
#[OA\Tag(name: 'Employer: applications', description: 'Отклики на вакансии работодателя')]
#[OA\Tag(name: 'Employer: orders', description: 'Заказ тарифов')]
#[OA\Tag(name: 'Resumes', description: 'Конструктор резюме кандидата и публичные резюме')]
#[OA\Tag(name: 'Workspaces', description: 'Мультитенантность: рабочие пространства работодателя и их участники')]
#[OA\Tag(name: 'Employer: resumes', description: 'Поиск кандидатов по базе резюме')]
#[OA\Tag(name: 'Employer: billing', description: 'Подписка работодателя: тарифы, счета, отмена')]
#[OA\Tag(name: 'Admin', description: 'Модерация и аудит (только is_admin)')]
class ApiSpec {}
