# Короткие команды для локального стека

up:            ## Собрать и поднять стек (http://localhost:8080)
	docker compose up -d --build

up-offline:    ## Сборка без сети: зависимости берутся из локальной папки vendor
	composer install --no-dev --prefer-dist
	VENDOR_SOURCE=local docker compose up -d --build

down:          ## Остановить стек
	docker compose down

reset:         ## Остановить и удалить данные (база, кэш, загрузки)
	docker compose down -v

logs:          ## Логи приложения
	docker compose logs -f app queue scheduler

shell:         ## Консоль внутри контейнера
	docker compose exec app sh

migrate:       ## Миграции
	docker compose exec app php artisan migrate --force

seed:          ## Демо-данные
	docker compose exec app php artisan db:seed --force

warm:          ## Прогреть кэш
	docker compose exec app php artisan cache:warm --fresh

check-net:     ## Проверить, видит ли сборка репозитории Debian и packagist
	docker run --rm debian:bookworm-slim sh -c "apt-get update >/dev/null 2>&1 && echo 'debian: ok'" || echo 'debian: нет доступа — задайте HTTP_PROXY или APT_MIRROR'
	docker run --rm composer:2 sh -c "composer diagnose 2>&1 | tail -3"

test-api:      ## Быстрая проверка основных эндпоинтов
	curl -s localhost:8080/api/v1/banks | head -c 200; echo
	curl -s "localhost:8080/api/v1/offers?per_page=3" | head -c 200; echo

.PHONY: up up-offline down reset logs shell migrate seed warm check-net test-api
