#!/usr/bin/env bash
# Выкладка API на сервере. Запускает GitHub Actions по SSH, можно и вручную:
#
#   ./scripts/deploy.sh sha-1a2b3c4     # конкретная сборка
#   ./scripts/deploy.sh latest          # последняя из main
#   ./scripts/deploy.sh rollback        # вернуть предыдущую версию
#
# Что делает: бэкап базы → скачивание образов → перезапуск → проверка /up (с базой).
# Если проверка не прошла — возвращает предыдущую версию и выходит с ошибкой.
# Миграции выполняет сам контейнер app при старте; при откате они НЕ отменяются —
# поэтому миграции пишем обратно совместимыми (добавить колонку, а не переименовать).
set -euo pipefail

cd "$(dirname "$0")/.."

COMPOSE=(docker compose -f docker-compose.prod.yml)
STATE_DIR=.deploy
BACKUP_DIR=backups
HEALTH_TIMEOUT="${HEALTH_TIMEOUT:-180}"   # миграции на большой базе идут не мгновенно
KEEP_BACKUPS="${KEEP_BACKUPS:-14}"

mkdir -p "$STATE_DIR" "$BACKUP_DIR"
[ -f .env ] || { echo "Нет .env — скопируйте .env.production.example в .env и заполните" >&2; exit 1; }

# Порт и профиль Caddy берём из .env, не исполняя его как скрипт
env_value() { grep -E "^$1=" .env | tail -n1 | cut -d= -f2- | tr -d "\"'" || true; }
APP_PORT="$(env_value APP_PORT)"; APP_PORT="${APP_PORT:-8080}"
if [ -n "$(env_value API_DOMAIN)" ] && [ "${USE_CADDY:-$(env_value USE_CADDY)}" != "false" ]; then
    COMPOSE+=(--profile caddy)
fi

# Общая сеть со стеком сайта (Caddy проксирует на него домен сайта): создаём, если её ещё нет
docker network inspect joble-edge >/dev/null 2>&1 || docker network create joble-edge >/dev/null

TARGET="${1:-latest}"
CURRENT="$(cat "$STATE_DIR/current" 2>/dev/null || true)"
PREVIOUS="$(cat "$STATE_DIR/previous" 2>/dev/null || true)"

if [ "$TARGET" = "rollback" ]; then
    [ -n "$PREVIOUS" ] || { echo "Нет предыдущей версии для отката" >&2; exit 1; }
    TARGET="$PREVIOUS"
fi

log() { printf '[%s] %s\n' "$(date '+%H:%M:%S')" "$*"; }

healthy() {
    local deadline=$((SECONDS + HEALTH_TIMEOUT))
    while [ $SECONDS -lt $deadline ]; do
        if curl -fsS --max-time 5 "http://127.0.0.1:${APP_PORT}/up" >/dev/null 2>&1; then
            return 0
        fi
        # Контейнер app упал при старте (ошибка миграции, нет APP_KEY) — ждать дальше нечего
        if [ "$("${COMPOSE[@]}" ps app --format '{{.State}}' 2>/dev/null)" = "restarting" ]; then
            sleep 10
            [ "$("${COMPOSE[@]}" ps app --format '{{.State}}' 2>/dev/null)" = "restarting" ] && return 1
        fi
        sleep 3
    done
    return 1
}

start() {
    IMAGE_TAG="$1" "${COMPOSE[@]}" up -d --remove-orphans
}

log "Выкладка: ${CURRENT:-(первая)} → $TARGET"

# 1. Бэкап базы до миграций новой версии
if [ -n "$("${COMPOSE[@]}" ps -q db 2>/dev/null)" ]; then
    file="$BACKUP_DIR/db-$(date +%Y%m%d-%H%M%S)-before-${TARGET}.sql.gz"
    log "Бэкап базы → $file"
    "${COMPOSE[@]}" exec -T db sh -c 'pg_dump -U "$POSTGRES_USER" -d "$POSTGRES_DB" --no-owner' | gzip > "$file"
    # shellcheck disable=SC2012 # имена файлов наши, без пробелов
    ls -1t "$BACKUP_DIR"/db-*.sql.gz 2>/dev/null | tail -n +$((KEEP_BACKUPS + 1)) | xargs -r rm -f
fi

# 2. Новые образы
log "Скачиваю образы $TARGET"
IMAGE_TAG="$TARGET" "${COMPOSE[@]}" pull app nginx

# 3. Перезапуск и проверка
start "$TARGET"
log "Жду /up (до ${HEALTH_TIMEOUT} с)…"
if healthy; then
    if [ "$CURRENT" != "$TARGET" ]; then
        [ -n "$CURRENT" ] && echo "$CURRENT" > "$STATE_DIR/previous"
        echo "$TARGET" > "$STATE_DIR/current"
    fi
    echo "$(date -Iseconds) $TARGET ok" >> "$STATE_DIR/history.log"
    # Старые образы — только висящие и старше недели: предыдущая версия нужна для отката
    docker image prune -f --filter "until=168h" >/dev/null || true
    log "Готово: $TARGET работает"
    echo "DEPLOYED=$TARGET"
    exit 0
fi

log "Новая версия не поднялась. Последние строки лога app:"
"${COMPOSE[@]}" logs --tail=60 app || true
echo "$(date -Iseconds) $TARGET failed" >> "$STATE_DIR/history.log"

if [ -n "$CURRENT" ] && [ "$CURRENT" != "$TARGET" ]; then
    log "Откат на $CURRENT"
    start "$CURRENT"
    if healthy; then
        log "Откат выполнен: работает $CURRENT"
        echo "ROLLBACK_TO=$CURRENT"
    else
        log "ВНИМАНИЕ: и предыдущая версия не поднялась — нужна ручная проверка"
        echo "ROLLBACK_FAILED=$CURRENT"
    fi
else
    echo "ROLLBACK_NONE"
fi
exit 1
