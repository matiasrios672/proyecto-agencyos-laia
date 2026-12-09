<?php

namespace App\Support;

use App\Models\User;

/**
 * Preferencias de avisos por persona: categoría × canal (campana, push, correo).
 * Se guardan en users.notification_prefs = {bell:{cat:bool}, push:{cat:bool}, mail:{cat:bool}}; sin dato, todo activado.
 * La categoría null es seguridad: nunca se puede apagar en ningún canal.
 */
class NotificationPrefs
{
    public const CHANNELS = ['bell', 'push', 'mail'];

    /** Categoría de un aviso según su clase; null = seguridad (siempre se envía). */
    public static function categoryFor(object $notification): ?string
    {
        return config('push.map')[$notification::class] ?? null;
    }

    /** @return array<int, string> */
    public static function categories(): array
    {
        return array_keys(config('push.categories'));
    }

    /** @return array<string, bool> categoría => activada en ese canal. */
    public static function forChannel(User $user, string $channel): array
    {
        $saved = (array) ($user->notification_prefs[$channel] ?? []);

        return collect(self::categories())->mapWithKeys(fn (string $c) => [$c => (bool) ($saved[$c] ?? true)])->all();
    }

    public static function wants(User $user, ?string $category, string $channel): bool
    {
        return $category === null || (self::forChannel($user, $channel)[$category] ?? true);
    }

    /** @return array<string, array<string, bool>> canal => categoría => activada. */
    public static function matrix(User $user): array
    {
        return collect(self::CHANNELS)->mapWithKeys(fn (string $ch) => [$ch => self::forChannel($user, $ch)])->all();
    }

    /** @param  array<string, array<string, bool>>  $changes  canal => categoría => valor (solo lo conocido). */
    public static function update(User $user, array $changes): void
    {
        $prefs = $user->notification_prefs ?? [];
        foreach (self::CHANNELS as $ch) {
            if (isset($changes[$ch])) {
                $prefs[$ch] = array_merge(self::forChannel($user, $ch), array_intersect_key($changes[$ch], array_flip(self::categories())));
            }
        }
        $user->forceFill(['notification_prefs' => $prefs])->save();
    }
}
