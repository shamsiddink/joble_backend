#!/usr/bin/env bash
# Сообщение в Telegram: telegram.sh "<b>текст</b> в HTML"
# Токен и чат — секреты TG_NOTIFY_BOT_TOKEN / TG_NOTIFY_CHAT_ID (и TG_NOTIFY_THREAD_ID для темы в группе).
# Без секретов молча выходит: форки и первые прогоны не падают из-за уведомлений.
set -uo pipefail

if [ -z "${TG_NOTIFY_BOT_TOKEN:-}" ] || [ -z "${TG_NOTIFY_CHAT_ID:-}" ]; then
    echo "Telegram: секреты не заданы — пропускаю"
    exit 0
fi

args=(--data-urlencode "chat_id=${TG_NOTIFY_CHAT_ID}"
      --data-urlencode "text=$1"
      --data-urlencode "parse_mode=HTML"
      --data-urlencode "disable_web_page_preview=true")
[ -n "${TG_NOTIFY_THREAD_ID:-}" ] && args+=(--data-urlencode "message_thread_id=${TG_NOTIFY_THREAD_ID}")

# Уведомление не должно ронять пайплайн: ошибку только печатаем
response="$(curl -sS --max-time 15 --retry 2 "https://api.telegram.org/bot${TG_NOTIFY_BOT_TOKEN}/sendMessage" "${args[@]}" 2>&1)"
[[ "$response" == *'"ok":true'* ]] || echo "Telegram: сообщение не отправлено (проверьте токен, chat_id и что бот добавлен в чат): ${response:0:200}"
exit 0
