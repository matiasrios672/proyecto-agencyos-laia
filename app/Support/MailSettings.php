<?php

namespace App\Support;

use Illuminate\Support\Facades\Mail;

/**
 * Aplica en runtime el SMTP configurado desde el panel del sysadmin.
 * Solo se activa si el sysadmin guardó un servidor explícito; si no, rige el mailer del .env.
 */
class MailSettings
{
    public static function apply(): void
    {
        try {
            $stored = Settings::all();
        } catch (\Throwable) {
            return; // Redis/DB aún no disponibles (p. ej. durante migraciones): se usa el .env.
        }

        // El remitente del panel vale aunque el servidor SMTP venga de las variables de entorno.
        config([
            'mail.from.address' => ($stored['smtp.from_address'] ?? null) ?: config('mail.from.address'),
            'mail.from.name' => ($stored['smtp.from_name'] ?? null) ?: config('mail.from.name'),
        ]);

        // Estética de los correos: define qué hoja de estilos usa el tema de Markdown.
        config(['mail.markdown.theme' => MailStyle::key()]);

        $host = $stored['smtp.host'] ?? null;
        if ($host === null || $host === '') {
            return;
        }

        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => $host,
            'mail.mailers.smtp.port' => (int) ($stored['smtp.port'] ?? 587),
            'mail.mailers.smtp.username' => $stored['smtp.username'] ?? null,
            'mail.mailers.smtp.password' => $stored['smtp.password'] ?? null,
            'mail.mailers.smtp.scheme' => ($stored['smtp.encryption'] ?? 'tls') === 'ssl' ? 'smtps' : 'smtp',
        ]);

        Mail::purge('smtp'); // fuerza a recrear el transporte con la nueva configuración
    }
}
