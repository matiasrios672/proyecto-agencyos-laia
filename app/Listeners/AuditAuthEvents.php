<?php

namespace App\Listeners;

use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;

/** Ingresos, salidas y restablecimientos de contraseña (cualquier vía: formulario, 2FA, invitación). */
class AuditAuthEvents
{
    public function handle(Login|Logout|PasswordReset $event): void
    {
        $user = $event->user;
        if (! $user) {
            return;
        }

        [$kind, $text] = match (true) {
            $event instanceof Login => ['login', 'Ingresó al sistema'],
            $event instanceof Logout => ['logout', 'Cerró sesión'],
            default => ['password_reset', 'Restableció su contraseña'],
        };

        $request = request();
        activity('security')->event($kind)->performedOn($user)->causedBy($user)
            ->withProperties(['ip' => $request?->ip(), 'agent' => mb_substr((string) $request?->userAgent(), 0, 200)])
            ->log($text);
    }
}
