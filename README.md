# jobflow.uz — API

Бэкенд доски IT-вакансий jobflow.uz. Только REST API, фронтенда нет: корень сайта ведёт на Swagger UI.

**Стек:** Laravel 12 · PHP 8.2+ · PostgreSQL 15+ с PostGIS · Laravel Sanctum (Bearer-токены) · L5-Swagger (OpenAPI 3.0).

---

## Что внутри

| Слой | Где лежит |
|---|---|
| Маршруты (58 штук, префикс `/api/v1`) | `routes/api.php` |
| Контроллеры | `app/Http/Controllers/Api/V1` (`Me`, `Employer`, `Admin`) |
| Валидация запросов | `app/Http/Requests` |
| Формат ответов | `app/Http/Resources` |
| Бизнес-логика | `app/Services` (`OfferSearch`, `OfferWriter`, `ApplicationService`, `CurrencyConverter`, `OfferIndexer`, `OfferStats`, `FileStorage`, `AuditLogger`) |
| Права доступа | `app/Policies` + middleware `admin`, `active` |
| Схема БД | `database/migrations` |
| Справочники и демо-данные | `database/seeders` |
| Документация OpenAPI | `app/OpenApi` (атрибуты PHP, не аннотации) |
| Настройки проекта | `config/jobflow.php` |

---

## Установка

**1. Зависимости**

```
composer install
```

**2. Файл окружения**

Скопируйте `.env.example` в `.env` и поправьте в нём:

* `APP_URL` — адрес, по которому открывается API;
* `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` — доступ к PostgreSQL;
* `L5_SWAGGER_CONST_HOST` — базовый адрес, который Swagger UI подставит в кнопку «Try it out» (обычно тот же, что `APP_URL`);
* `JOBFLOW_OFFER_TTL_DAYS`, `JOBFLOW_PER_PAGE`, `JOBFLOW_CV_MAX_KB` — при необходимости.

Затем сгенерируйте ключ:

```
php artisan key:generate
```

**3. База данных**

Нужна пустая база. Расширение `pg_trgm` входит в стандартную поставку PostgreSQL и создаётся миграцией `2026_09_22_000100_enable_postgres_extensions`.

С PostGIS сложнее: его нужно поставить в саму СУБД, а `CREATE EXTENSION postgis` требует прав суперпользователя. Поэтому он необязателен — в `.env` есть переключатель:

* `JOBFLOW_POSTGIS=true` (по умолчанию) — у `offer_locations` и `cities` появляется вычисляемая колонка `location geography(Point,4326)` с GIST-индексом, выборка по области карты идёт через `ST_MakeEnvelope`.
* `JOBFLOW_POSTGIS=false` — колонка и GIST не создаются, вместо них обычный индекс `(lat, lng)`, а область карты фильтруется через `BETWEEN` по координатам. Ответы API и кластеризация не меняются.

Если PostgreSQL ставился установщиком EDB (типичный вариант на Windows), PostGIS добавляется через **Application Stack Builder** → *Spatial Extensions* → *PostGIS Bundle*. После установки — `CREATE EXTENSION postgis;` в нужной базе от суперпользователя, и флаг можно оставить `true`. Переключать флаг после миграций нельзя: нужен `migrate:fresh`.

```
php artisan migrate --seed
```

`--seed` загружает справочники (валюты, 14 регионов с городами, 25 категорий включая Banking, навыки, типы договоров, тарифы) и, если `APP_ENV` не `production`, демо-данные: 24 вымышленные компании и 3000 вакансий.

Только справочники, без демо-данных:

```
php artisan db:seed --class=DictionarySeeder
```

**4. Документация**

```
php artisan l5-swagger:generate
```

В `.env` стоит `L5_SWAGGER_GENERATE_ALWAYS=true` — документация перегенерируется на каждый запрос, для продакшена выключите.

**5. Запуск**

```
php artisan serve
```

Swagger UI: `/api/documentation`, сама спецификация: `/docs` (`storage/api-docs/api-docs.json`).

Демо-пользователи, пароль у всех `password`:

| Логин | Роль |
|---|---|
| `admin@jobflow.uz` | модератор (`is_admin`) |
| `employer@jobflow.uz` | владелец трёх компаний |
| `candidate@jobflow.uz` | кандидат с профилем, закладками и откликами |

---

## Авторизация

`POST /api/v1/auth/register` или `POST /api/v1/auth/login` возвращают токен Sanctum. Дальше — заголовок `Authorization: Bearer <token>`. В Swagger UI нажмите **Authorize** и вставьте токен.

Лимиты: 10 запросов в минуту на `/auth/*`, 30 откликов в час на `/offers/{offer}/apply`, 120 запросов в минуту на остальное (`app/Providers/AppServiceProvider.php`).

Дополнительно: `Accept-Language: uz|ru|en` (или `?lang=`) переключает язык справочников, `?currency=UZS|USD|EUR` — валюту, в которой отдаются зарплаты.

---

## Группы маршрутов

* **Публичные** — `/categories`, `/regions`, `/skills`, `/dictionaries`, `/plans`, `/companies/{slug}`, лента `/offers` с фильтрами, `/offers/facets`, `/offers/map`, `/offers/{offer}`, отклик `/offers/{offer}/apply` (можно без регистрации).
* **Кандидат** (`/me/*`) — профиль и резюме, закладки, отклики и их отзыв, подписки на поиск, уведомления.
* **Работодатель** (`/employer/*`) — компании, логотип, участники; вакансии (создание, правка, `transition`: submit / pause / resume / close, статистика); отклики и скачивание резюме; заказы тарифов.
* **Админ** (`/admin/*`, только `is_admin`) — очередь модерации, `approve` / `reject`, подтверждение и блокировка компаний, журнал действий.

Полные описания параметров и тел запросов — в Swagger UI.

---

## Как устроен поиск и зарплаты

* Зарплата хранится так, как её указал работодатель (`offer_salaries`: валюта, период, тип договора, несколько вилок на вакансию). Для фильтра «от суммы» и сортировки в `offers` лежат денормализованные `salary_min_uzs` / `salary_max_uzs` — месячная сумма в сумах. Их пересчитывает только функция БД `recalc_offer_salary()`.
* Поиск — `tsvector` с конфигурацией `simple` (тексты смешанные uz/ru/en), префиксный: «pyth» находит Python. Вектор собирает функция `rebuild_offer_search()`.
* Обе функции вызываются из `OfferIndexer` после каждого сохранения вакансии и целиком — после загрузки курсов.
* Карта: `offer_locations.location` — вычисляемая колонка `geography(Point)` из `lat`/`lng` с GIST-индексом. При `zoom < 12` ответ `/offers/map` — кластеры по сетке, иначе отдельные точки.
* Счётчики категорий и регионов — материализованные представления `mv_category_counts` и `mv_region_counts`.

---

## Команды и планировщик

| Команда | Что делает | Расписание (`routes/console.php`) |
|---|---|---|
| `rates:fetch` | курсы ЦБ РУз → `exchange_rates`, затем пересчёт зарплат | ежедневно 09:30 (Asia/Tashkent) |
| `offers:expire` | снимает вакансии с истёкшим `expires_at` | ежечасно |
| `stats:refresh` | обновляет материализованные счётчики | каждые 5 минут |
| `alerts:send {instant\|daily\|weekly}` | уведомления по сохранённым поискам | каждые 15 минут / ежедневно / по понедельникам |

Чтобы расписание работало, на сервере нужен один cron-вызов `php artisan schedule:run` раз в минуту.

Адрес источника курсов — `JOBFLOW_CBU_RATES_URL` в `.env`, коэффициенты приведения периода к месяцу — `config/jobflow.php` (они продублированы в SQL-функции `recalc_offer_salary`, менять надо в обоих местах).

---

## Что не входит

* Приём оплаты. `POST /employer/orders` создаёт заказ в статусе `pending`; интеграцию с Payme / Click / Uzum и таблицу их транзакций нужно добавлять отдельно.
* Отправка писем: уведомления пишутся только в канал `database` (`app/Notifications`). Чтобы добавить почту, допишите `'mail'` в метод `via()`.
* Вход через Google / OneID: таблица `user_identities` под это готова, самого потока нет.
* Хранение файлов — диск из `FILESYSTEM_DISK` (по умолчанию локальный). Для S3/MinIO поправьте `config/filesystems.php`, код загрузки (`app/Services/FileStorage.php`) менять не нужно.

---

## Проверено

Миграции с нуля, сиды, все 58 маршрутов живыми HTTP-запросами (регистрация → компания → вакансия → модерация → публикация → лента, фасеты, карта → отклик → смена статуса → уведомление → скачивание резюме), четыре artisan-команды, генерация спецификации и её валидация валидатором OpenAPI 3.0.
