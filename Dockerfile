# syntax=docker/dockerfile:1

# Образ API. Собран на Debian-варианте php: репозитории Alpine за прокси
# отдавали неполный индекс (часть пакетов «no such package»), у Debian
# индексы подписаны и тянутся по http, поэтому подмена TLS ему не мешает.
#
# Сборка рассчитана на корпоративный контур:
#   - корневой сертификат прокси берётся из docker/certs;
#   - бинарь composer копируется из образа, а не качается с getcomposer.org;
#   - VENDOR_SOURCE=local собирает образ вообще без доступа к packagist.

ARG PHP_VERSION=8.3
ARG VENDOR_SOURCE=remote
# Можно подменить базу на образ, где нужные расширения уже собраны —
# тогда apt при сборке не понадобится вовсе
ARG BASE_IMAGE=php:${PHP_VERSION}-fpm

FROM composer:2 AS composer_bin

# --- База: PHP с расширениями ---
FROM ${BASE_IMAGE} AS base

ARG HTTP_PROXY=""
ARG HTTPS_PROXY=""
ARG NO_PROXY="localhost,127.0.0.1"
# Зеркало Debian для закрытого контура, например http://mirror.example.uz/debian
ARG APT_MIRROR=""
# false — не ставить phpredis через pecl (если pecl недоступен за прокси)
ARG INSTALL_PHPREDIS="true"
# true — оставить только основной репозиторий Debian. Прокси часто режет
# deb.debian.org/debian-security, и сборка висит на повторах из-за одного
# libssl-dev; из main он ставится без проблем.
ARG APT_SKIP_SECURITY="true"
# Зеркало репозитория безопасности, если основной недоступен, а обновления нужны
ARG APT_SECURITY_MIRROR=""

ENV HTTP_PROXY=${HTTP_PROXY} HTTPS_PROXY=${HTTPS_PROXY} NO_PROXY=${NO_PROXY} \
    http_proxy=${HTTP_PROXY} https_proxy=${HTTPS_PROXY} no_proxy=${NO_PROXY} \
    DEBIAN_FRONTEND=noninteractive

# Корневой сертификат прокси — иначе composer и curl внутри образа
# спотыкаются на перехваченном TLS
COPY docker/certs/ /usr/local/share/ca-certificates/
RUN set -eux; \
    rm -f /usr/local/share/ca-certificates/README.md; \
    update-ca-certificates

# Источники apt: основной репозиторий, при необходимости — ещё и security
RUN set -eux; \
    . /etc/os-release; \
    MAIN="${APT_MIRROR:-http://deb.debian.org/debian}"; \
    if [ "${APT_SKIP_SECURITY}" = "true" ] || [ -n "${APT_SECURITY_MIRROR}" ]; then \
        printf 'Types: deb\nURIs: %s\nSuites: %s\nComponents: main\nSigned-By: /usr/share/keyrings/debian-archive-keyring.gpg\n' \
            "${MAIN}" "${VERSION_CODENAME}" > /etc/apt/sources.list.d/debian.sources; \
        if [ -n "${APT_SECURITY_MIRROR}" ]; then \
            printf '\nTypes: deb\nURIs: %s\nSuites: %s-security\nComponents: main\nSigned-By: /usr/share/keyrings/debian-archive-keyring.gpg\n' \
                "${APT_SECURITY_MIRROR}" "${VERSION_CODENAME}" >> /etc/apt/sources.list.d/debian.sources; \
        fi; \
        rm -f /etc/apt/sources.list; \
    elif [ -n "${APT_MIRROR}" ]; then \
        sed -i "s|http://deb.debian.org/debian|${APT_MIRROR}|g" /etc/apt/sources.list.d/debian.sources 2>/dev/null || true; \
        sed -i "s|http://deb.debian.org/debian|${APT_MIRROR}|g" /etc/apt/sources.list 2>/dev/null || true; \
    fi

# Загрузка пакетов через корпоративный прокси часто срывается на середине,
# поэтому повторы, увеличенные таймауты и вторая попытка с --fix-missing.
# Если в базовом образе расширения уже есть, шаг пропускается.
RUN set -eux; \
    if php -m | grep -q pdo_pgsql; then \
        echo 'Расширения уже в базовом образе — apt не нужен'; \
    else \
        APT_OPTS="-o Acquire::Retries=3 -o Acquire::http::Timeout=30 -o Acquire::https::Timeout=30 -o Acquire::ForceIPv4=true"; \
        apt-get $APT_OPTS update; \
        # В образе стоит libssl из security, а в main версия чуть старее.
        # Без security-репозитория apt отказывается ставить libssl-dev,
        # поэтому явно просим пару libssl3t64 + libssl-dev из main.
        SSL_VERSION="$(apt-cache policy libssl-dev | awk '/Candidate:/{print $2}')"; \
        SSL_PACKAGES=""; \
        if [ -n "$SSL_VERSION" ] && [ "$SSL_VERSION" != "(none)" ]; then \
            SSL_PACKAGES="libssl3t64=$SSL_VERSION libssl-dev=$SSL_VERSION"; \
        fi; \
        apt-get $APT_OPTS install -y --no-install-recommends --allow-downgrades \
            $SSL_PACKAGES ${PHPIZE_DEPS} libpq-dev libicu-dev libzip-dev \
        || { \
            echo 'Повторная попытка загрузки пакетов…'; \
            apt-get $APT_OPTS update; \
            apt-get $APT_OPTS install -y --no-install-recommends --allow-downgrades --fix-missing \
                $SSL_PACKAGES ${PHPIZE_DEPS} libpq-dev libicu-dev libzip-dev; \
        }; \
        docker-php-ext-install -j"$(nproc)" pdo_pgsql intl zip bcmath pcntl opcache; \
    fi; \
    rm -rf /var/lib/apt/lists/*

# phpredis — быстрый клиент Redis. Если pecl недоступен за прокси, сборка не падает:
# точка входа увидит отсутствие расширения и переключит кэш на файлы.
RUN set -eux; \
    if [ "${INSTALL_PHPREDIS}" = "true" ] && ! php -m | grep -qi '^redis$'; then \
        (pecl install redis && docker-php-ext-enable redis) || echo 'phpredis не установлен — кэш переключится на файлы'; \
    fi; \
    rm -rf /tmp/pear

COPY --from=composer_bin /usr/bin/composer /usr/local/bin/composer

WORKDIR /var/www/html

# --- Зависимости: из packagist (по умолчанию) ---
FROM base AS vendor-remote
WORKDIR /app
COPY composer.json composer.lock* ./
# Зеркало Composer для закрытого контура, например https://mirror.example/repo/packagist/
ARG COMPOSER_MIRROR=""
# true — не проверять TLS у packagist (крайняя мера, если сертификат добавить нельзя)
ARG COMPOSER_INSECURE="false"
RUN set -eux; \
    if [ -n "${COMPOSER_MIRROR}" ]; then composer config -g repos.packagist composer "${COMPOSER_MIRROR}"; fi; \
    if [ "${COMPOSER_INSECURE}" = "true" ]; then \
        composer config -g disable-tls true; \
        composer config -g secure-http false; \
    fi; \
    composer install --no-dev --no-scripts --no-autoloader --prefer-dist --ignore-platform-reqs

# --- Зависимости: из готовой локальной папки vendor (сборка без packagist) ---
FROM base AS vendor-local
WORKDIR /app
COPY vendor ./vendor

FROM vendor-${VENDOR_SOURCE} AS vendor-final

# --- Приложение ---
FROM base AS app

COPY --from=vendor-final /app/vendor ./vendor
COPY . .

# Автозагрузчик с классовой картой — быстрее на каждом запросе
RUN composer dump-autoload --no-dev --classmap-authoritative --no-scripts

COPY docker/php.ini /usr/local/etc/php/conf.d/99-jobflow.ini
COPY docker/entrypoint.sh /usr/local/bin/entrypoint
RUN chmod +x /usr/local/bin/entrypoint \
    && mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

EXPOSE 9000
ENTRYPOINT ["entrypoint"]
CMD ["php-fpm"]
