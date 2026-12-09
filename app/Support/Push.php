<?php

namespace App\Support;

use App\Models\PushSubscription;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

/** Envío de avisos push (Web Push + VAPID) respetando las preferencias de cada persona. */
class Push
{
    public static function enabled(): bool
    {
        return filled(config('push.public_key')) && filled(config('push.private_key'));
    }

    /** Categoría de un aviso según su clase; null = seguridad (siempre se envía). */
    public static function categoryFor(object $notification): ?string
    {
        return config('push.map')[$notification::class] ?? null;
    }

    /** @return array<string, bool> categoría => activada (por defecto todas activadas). */
    public static function prefsFor(User $user): array
    {
        $saved = (array) ($user->notification_prefs['push'] ?? []);

        return collect(array_keys(config('push.categories')))
            ->mapWithKeys(fn (string $c) => [$c => (bool) ($saved[$c] ?? true)])->all();
    }

    public static function wants(User $user, ?string $category): bool
    {
        return $category === null || (self::prefsFor($user)[$category] ?? true);
    }

    /**
     * Envía el aviso a todos los dispositivos de la persona. Devuelve cuántos se enviaron.
     *
     * @param  array{title: string, body?: string, url?: string|null, tag?: string|null}  $payload
     */
    public static function send(User $user, array $payload, ?string $category = null): int
    {
        if (! self::enabled() || ! self::wants($user, $category)) {
            return 0;
        }

        $subs = $user->pushSubscriptions()->get();
        if ($subs->isEmpty()) {
            return 0;
        }

        $body = json_encode([
            'title' => mb_substr($payload['title'], 0, 100),
            'body' => mb_substr((string) ($payload['body'] ?? ''), 0, 240),
            'url' => self::safeUrl($payload['url'] ?? null),
            'tag' => $payload['tag'] ?? null,
            'unread' => $user->unreadNotifications()->count(),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        try {
            $webPush = new WebPush(['VAPID' => [
                'subject' => config('push.subject'),
                'publicKey' => config('push.public_key'),
                'privateKey' => config('push.private_key'),
            ]], ['TTL' => 86400, 'urgency' => 'normal'], 10);
        } catch (\Throwable $e) {
            Log::warning('Push: claves VAPID inválidas: '.$e->getMessage());

            return 0;
        }

        $byEndpoint = $subs->keyBy('endpoint');
        foreach ($subs as $sub) {
            $webPush->queueNotification(
                Subscription::create(['endpoint' => $sub->endpoint, 'publicKey' => $sub->p256dh, 'authToken' => $sub->auth, 'contentEncoding' => 'aes128gcm']),
                $body,
            );
        }

        $sent = 0;
        foreach ($webPush->flush() as $report) {
            /** @var PushSubscription|null $sub */
            $sub = $byEndpoint[$report->getRequest()->getUri()->__toString()] ?? null;
            if ($report->isSuccess()) {
                $sent++;
                $sub?->forceFill(['last_used_at' => now()])->save();
            } elseif ($report->isSubscriptionExpired()) {
                $sub?->delete(); // el navegador ya no la acepta (desinstalaron o revocaron el permiso)
            } else {
                Log::info('Push no enviado: '.$report->getReason());
            }
        }

        return $sent;
    }

    /** Solo rutas internas: un aviso nunca debe llevar a otro sitio. */
    private static function safeUrl(?string $url): string
    {
        return $url && str_starts_with($url, '/') && ! str_starts_with($url, '//') ? $url : '/';
    }
}
