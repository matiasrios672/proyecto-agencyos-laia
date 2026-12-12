<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

/** Utilidades de la bitácora de auditoría (pedidos HTTP). */
class Audit
{
    /** Nombres en castellano de lo que se audita. */
    public const SUBJECTS = [
        'Client' => 'Cliente', 'ClientService' => 'Servicio de cliente', 'Invoice' => 'Factura', 'Quote' => 'Presupuesto',
        'QuoteItem' => 'Ítem de presupuesto', 'Expense' => 'Gasto', 'TeamPayout' => 'Pago a equipo', 'Lead' => 'Lead',
        'KanbanCard' => 'Tarjeta', 'ContentGrid' => 'Calendario de contenido', 'CatalogService' => 'Servicio del catálogo',
        'ClientLink' => 'Enlace de cliente', 'MailTemplate' => 'Plantilla de correo', 'Announcement' => 'Comunicado',
        'User' => 'Usuario', 'VaultItem' => 'Credencial', 'Setting' => 'Configuración',
    ];

    /** Campos cuyo valor jamás se guarda. */
    private const SENSITIVE = ['password', 'password_confirmation', 'current_password', 'new_password', 'secret', 'token', 'code', 'recovery_code', 'two_factor_code', '_token', 'notes', 'html', 'body', 'message', 'content', 'attachments'];

    /** Rutas de ruido (latidos, suscripciones push, estado de lectura, escritura en vivo). */
    private const SKIP = ['push.*', 'presence.*', 'profile.location', 'profile.location.destroy', 'messages.typing', 'messages.read', 'notifications.read', 'notifications.read_all', 'broadcasting.auth'];

    /** Lecturas que también se auditan: descargas y exportaciones. */
    private const AUDITED_READS = ['*.pdf', '*.export', '*.download', 'admin.audit.export'];

    public static function shouldLog(Request $request): bool
    {
        $route = $request->route()?->getName();
        // La autorización de Echo (/broadcasting/auth) no tiene nombre de ruta y se repite sin parar: no es una acción de la persona.
        if ($request->is('broadcasting/auth')) {
            return false;
        }
        if ($route !== null && $request->routeIs(...self::SKIP)) {
            return false;
        }
        if ($request->isMethodSafe()) {
            return $route !== null && $request->routeIs(...self::AUDITED_READS);
        }

        return true;
    }

    public static function request(Request $request, int $status): void
    {
        $route = $request->route()?->getName();
        $payload = self::sanitize($request->except(['_token', '_method']));

        activity('http')
            ->causedBy($request->user())
            ->event(strtolower($request->method()))
            ->withProperties(array_filter([
                'method' => $request->method(),
                'route' => $route,
                'path' => '/'.ltrim($request->path(), '/'),
                'status' => $status,
                'ip' => $request->ip(),
                'agent' => mb_substr((string) $request->userAgent(), 0, 200),
                'input' => $payload ?: null,
                'view_as' => $request->attributes->get('view_as') ? true : null,
            ], fn ($v) => $v !== null))
            ->log(self::describe($request, $status));
    }

    private static function describe(Request $request, int $status): string
    {
        $verb = match ($request->method()) {
            'POST' => 'Envió',
            'PUT', 'PATCH' => 'Actualizó',
            'DELETE' => 'Eliminó',
            default => 'Consultó',
        };
        $ok = $status >= 200 && $status < 400 ? '' : " (falló: {$status})";

        return $verb.' '.'/'.ltrim($request->path(), '/').$ok;
    }

    /** Recorta textos largos y tapa campos sensibles; archivos se anotan por nombre. */
    public static function sanitize(array $data, int $depth = 0): array
    {
        $out = [];
        foreach ($data as $k => $v) {
            if (is_string($k) && in_array(strtolower($k), self::SENSITIVE, true)) {
                $out[$k] = '••••';
            } elseif (is_array($v)) {
                $out[$k] = $depth >= 3 ? '[…]' : self::sanitize($v, $depth + 1);
            } elseif ($v instanceof UploadedFile) {
                $out[$k] = 'archivo: '.$v->getClientOriginalName();
            } elseif (is_string($v) && mb_strlen($v) > 200) {
                $out[$k] = mb_substr($v, 0, 200).'… ('.mb_strlen($v).' caracteres)';
            } else {
                $out[$k] = $v;
            }
        }

        return array_slice($out, 0, 60, true);
    }
}
