#!/bin/sh
set -e

cd /var/www/html

# Пул php-fpm. В базовом образе всего 5 рабочих процессов — на нагрузочных
# прогонах это первое узкое место: запросы встают в очередь и упираются в таймаут.
cat > /usr/local/etc/php-fpm.d/zz-jobflow.conf <<CONF
[www]
pm = ${PHP_FPM_PM:-dynamic}
pm.max_children = ${PHP_FPM_MAX_CHILDREN:-12}
pm.start_servers = ${PHP_FPM_START_SERVERS:-4}
pm.min_spare_servers = ${PHP_FPM_MIN_SPARE:-4}
pm.max_spare_servers = ${PHP_FPM_MAX_SPARE:-8}
pm.max_requests = ${PHP_FPM_MAX_REQUESTS:-500}
pm.status_path = /fpm-status
CONF

# Ждём базу и Redis: контейнеры поднимаются параллельно
until php -r "new PDO('pgsql:host='.getenv('DB_HOST').';port='.getenv('DB_PORT').';dbname='.getenv('DB_DATABASE'), getenv('DB_USERNAME'), getenv('DB_PASSWORD'));" 2>/dev/null; do
    echo "Ждём PostgreSQL…"
    sleep 2
done

# Клиент Redis выбираем по факту: расширение phpredis, иначе библиотека predis,
# иначе запасные драйверы — чтобы стек поднялся в любом случае
if php -m | grep -qi '^redis$'; then
    export REDIS_CLIENT=phpredis
elif [ -d vendor/predis ]; then
    export REDIS_CLIENT=predis
else
    echo 'ВНИМАНИЕ: клиент Redis не найден — кэш и очередь переключены на базу, сессии на файлы.'
    echo 'Поставьте расширение phpredis или выполните composer require predis/predis.'
    # Кэш именно в базе, а не в файлах: том storage общий для app, queue и scheduler,
    # и каталоги файлового кэша, созданные от root (планировщик, docker compose exec),
    # закрыты для php-fpm — вход в админку падал на fopen(storage/framework/cache/data/…)
    export CACHE_STORE=database
    export SESSION_DRIVER=file
    export QUEUE_CONNECTION=database
fi

if [ ! -f .env ]; then
    cp .env.example .env
fi

if ! grep -q '^APP_KEY=base64:' .env; then
    php artisan key:generate --force
fi

php artisan migrate --force

# Демо-данные ставятся один раз: маркер лежит в storage, переживает перезапуск
if [ "${SEED_DEMO}" = "true" ] && [ ! -f storage/app/.seeded ]; then
    php artisan db:seed --force
    touch storage/app/.seeded
fi

# Нагрузочные данные: включаются переменной STRESS_OFFERS=200000 и создаются один раз
if [ -n "${STRESS_OFFERS}" ] && [ "${STRESS_OFFERS}" != "0" ] && [ ! -f storage/app/.stressed ]; then
    echo "Генерация ${STRESS_OFFERS} вакансий для нагрузочной проверки…"
    php artisan offers:stress "${STRESS_OFFERS}"
    touch storage/app/.stressed
fi

php artisan storage:link 2>/dev/null || true

# Кэш конфигурации, маршрутов, событий и представлений + прогрев ответов
php artisan optimize
php artisan l5-swagger:generate || true
php artisan cache:warm || true

# Артизан-команды выше выполняются от root и создают файлы кэша и логов.
# Без этого php-fpm (www-data) не может писать в storage: загрузка файлов,
# логи и файловый кэш падают с 500.
chown -R www-data:www-data storage bootstrap/cache

# Очередь и планировщик работают от того же пользователя, что и php-fpm:
# иначе их логи и файлы в общем storage принадлежат root и сайт не может в них писать
if [ "$1" != "php-fpm" ] && [ "$(id -u)" = "0" ] && command -v runuser >/dev/null 2>&1; then
    exec runuser -u www-data -- "$@"
fi

exec "$@"
