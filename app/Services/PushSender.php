<?php

namespace App\Services;

use App\Models\PushSubscription;
use App\Models\User;
use App\Notifications\ChatEvent;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Уведомления браузеру. Запись в колокольчик идёт всегда, а подписанным
 * устройствам дополнительно уходит Web Push без тела («тикл»): по нему
 * сервис-воркер сам забирает свежие уведомления из /me/notifications.
 *
 * Пуш с телом требует шифрования aes128gcm — его добавит пакет
 * minishlink/web-push, если понадобится; ключи VAPID берутся из config/push.php.
 */
class PushSender
{
    /** @param list<int> $userIds */
    public function send(array $userIds, string $title, string $body, array $data = []): void
    {
        if (! $userIds) {
            return;
        }

        $users = User::whereIn('id', $userIds)->get();
        Notification::send($users, new ChatEvent($title, $body, $data));

        if (! config('push.vapid.private_key')) {
            return;
        }

        foreach (PushSubscription::whereIn('user_id', $userIds)->get() as $subscription) {
            $this->tickle($subscription);
        }
    }

    private function tickle(PushSubscription $subscription): void
    {
        try {
            $response = Http::withHeaders([
                'TTL' => '600',
                'Authorization' => 'vapid t='.$this->token($subscription->endpoint).', k='.config('push.vapid.public_key'),
            ])->timeout(5)->post($subscription->endpoint);

            // 404 и 410 означают, что подписка больше не действительна
            if (in_array($response->status(), [404, 410], true)) {
                $subscription->delete();
            } else {
                $subscription->forceFill(['last_used_at' => now()])->save();
            }
        } catch (Throwable $error) {
            logger()->warning('Push не доставлен: '.$error->getMessage());
        }
    }

    /** Подписанный JWT для VAPID (ES256). */
    private function token(string $endpoint): string
    {
        $parts = parse_url($endpoint);
        $claims = [
            'aud' => $parts['scheme'].'://'.$parts['host'],
            'exp' => time() + 12 * 3600,
            'sub' => config('push.vapid.subject'),
        ];

        $segments = [
            $this->base64url(json_encode(['typ' => 'JWT', 'alg' => 'ES256'])),
            $this->base64url(json_encode($claims)),
        ];
        $input = implode('.', $segments);

        openssl_sign($input, $der, config('push.vapid.private_key'), OPENSSL_ALGO_SHA256);

        return $input.'.'.$this->base64url($this->derToJose($der));
    }

    /** Подпись OpenSSL приходит в DER, а JWT ждёт пару r||s по 32 байта. */
    private function derToJose(string $der): string
    {
        $offset = 4 + (ord($der[3]) === 33 ? 1 : 0);
        $r = substr($der, $offset, 32);
        $sOffset = $offset + 32 + 2 + (ord($der[$offset + 33]) === 33 ? 1 : 0);

        return $r.substr($der, $sOffset, 32);
    }

    private function base64url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
