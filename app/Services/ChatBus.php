<?php

namespace App\Services;

use Illuminate\Support\Facades\Redis;
use Throwable;

/**
 * Шина событий чата на Redis. Сообщения, прочтение и «печатает» кладутся
 * в короткий список на ветку, а поток читает только новые элементы.
 *
 * Так в живом режиме не опрашивается PostgreSQL: на открытую ветку приходится
 * пара дешёвых операций Redis в секунду, а «печатает» вообще не доходит до базы.
 */
class ChatBus
{
    /** Сколько событий держим в ветке и как долго она живёт без активности. */
    private const KEEP = 200;

    private const TTL = 86400;

    public function publish(int $conversationId, string $event, array $payload = []): void
    {
        $this->safely(function () use ($conversationId, $event, $payload) {
            $key = $this->key($conversationId);

            Redis::rpush($key, json_encode(['event' => $event, 'data' => $payload], JSON_UNESCAPED_UNICODE));
            Redis::ltrim($key, -self::KEEP, -1);
            Redis::expire($key, self::TTL);
        });
    }

    /** Текущая длина ленты: с неё поток начинает, чтобы не присылать старое. */
    public function cursor(int $conversationId): int
    {
        return (int) ($this->safely(fn () => Redis::llen($this->key($conversationId))) ?? 0);
    }

    /**
     * События после позиции $from.
     *
     * @return array{0: int, 1: list<array{event: string, data: array}>}
     */
    public function since(int $conversationId, int $from): array
    {
        $length = $this->cursor($conversationId);

        if ($length <= $from) {
            return [max($from, $length), []];
        }

        $raw = $this->safely(fn () => Redis::lrange($this->key($conversationId), $from, -1)) ?? [];
        $events = array_values(array_filter(array_map(
            fn ($item) => json_decode((string) $item, true),
            $raw,
        )));

        return [$length, $events];
    }

    /** Доступен ли Redis: без него поток работает по старинке, опросом базы. */
    public function available(): bool
    {
        return $this->safely(fn () => Redis::ping() !== null) === true;
    }

    private function key(int $conversationId): string
    {
        return "chat:{$conversationId}:events";
    }

    /** Чат не должен падать из-за недоступного Redis. */
    private function safely(callable $callback): mixed
    {
        try {
            return $callback();
        } catch (Throwable $error) {
            logger()->warning('Шина чата недоступна: '.$error->getMessage());

            return null;
        }
    }
}
