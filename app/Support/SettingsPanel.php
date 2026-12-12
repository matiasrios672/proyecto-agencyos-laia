<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Lógica compartida de los paneles de ajustes (Configuración del sistema, Ajustes de mora, Ajustes de leads).
 * Cada panel edita solo los grupos de config('laia.settings') que le corresponden; las claves no cambian,
 * así que Settings::get() funciona igual en todo el código.
 */
class SettingsPanel
{
    /** Grupos que se editan junto a su módulo y no aparecen en /admin/configuracion. */
    public static function moduleGroups(): array
    {
        return array_values(array_unique(array_merge(...array_values(config('laia.settings_modules')))));
    }

    /** Grupos que quedan en /admin/configuracion (infraestructura, marca, seguridad, banco). */
    public static function adminGroups(): array
    {
        return array_values(array_diff(array_keys(config('laia.settings')), self::moduleGroups()));
    }

    /** Grupos de /admin/configuracion que puede editar `$user`: el CEO no toca lo técnico (SMTP, seguridad). */
    public static function adminGroupsFor(User $user): array
    {
        return $user->isSysadmin()
            ? self::adminGroups()
            : array_values(array_diff(self::adminGroups(), config('laia.technical_settings_groups')));
    }

    /** @return array<string, list<array<string, mixed>>> grupo => campos (los secretos nunca viajan). */
    public static function fields(array $groups): array
    {
        $values = Settings::all();
        $out = [];

        foreach (Settings::definitions() as $key => $def) {
            if (! in_array($def['group'], $groups, true)) {
                continue;
            }
            $current = $values[$key] ?? null;
            $out[$def['group']][] = [
                'key' => $key,
                'label' => $def['label'],
                'type' => $def['type'],
                'secret' => $def['secret'],
                'value' => $def['secret'] ? '' : ($current ?? $def['default'] ?? ''),
                'configured' => $current !== null && $current !== '',
            ];
        }

        return $out;
    }

    /** Valida y guarda solo las claves de los grupos indicados; registra auditoría. */
    public static function save(Request $request, array $groups, string $logMessage): void
    {
        $allowed = array_filter(Settings::definitions(), fn ($d) => in_array($d['group'], $groups, true));

        $data = $request->validate([
            'values' => ['required', 'array'],
            'values.*' => ['nullable', 'string', 'max:2000'],
        ]);
        $values = array_intersect_key($data['values'], $allowed);

        foreach (['brand.email', 'smtp.from_address'] as $key) {
            $email = trim((string) ($values[$key] ?? ''));
            if ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw ValidationException::withMessages(["values.{$key}" => 'Escribí un email válido.']);
            }
        }

        $digestTime = trim((string) ($values['digest.time'] ?? ''));
        if ($digestTime !== '' && ! preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $digestTime)) {
            throw ValidationException::withMessages(['values.digest.time' => 'Escribí la hora como HH:MM, por ejemplo 07:00.']);
        }

        $meeting = trim((string) ($values['leads.meeting_url'] ?? ''));
        if ($meeting !== '' && ! preg_match('#^https://[^\s\[\]|]+$#i', $meeting)) {
            throw ValidationException::withMessages(['values.leads.meeting_url' => 'El enlace tiene que empezar con https://']);
        }

        // Los números no pueden ser negativos ni texto.
        foreach ($values as $key => $value) {
            if ($allowed[$key]['type'] === 'number' && trim((string) $value) !== '' && (! is_numeric($value) || (float) $value < 0)) {
                throw ValidationException::withMessages(["values.{$key}" => 'Escribí un número igual o mayor a 0.']);
            }
        }

        foreach ($values as $key => $value) {
            // Secreto vacío = no modificar el valor actual.
            if ($allowed[$key]['secret'] && ($value === null || $value === '')) {
                continue;
            }
            Settings::set($key, $value);
        }

        activity('settings')->causedBy($request->user())
            ->withProperties(['keys' => array_keys($values)])
            ->log($logMessage);
    }
}
