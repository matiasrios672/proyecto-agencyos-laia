<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * «Ver como»: el Superadmin mira el sistema tal como lo ve otra persona (Dirección o un empleado) para mostrarlo.
 * La sesión sigue siendo del Superadmin; en cada pedido se le presta la identidad de la otra persona y la vista es
 * SOLO LECTURA: cualquier acción que cambie datos se bloquea, así nada queda hecho a nombre de otro.
 */
class ApplyViewAs
{
    /** Cookie cifrada «idReal:idMirado». Va en cookie y no en sesión: los pedidos en paralelo no la pisan al salir. */
    public const COOKIE = 'laia_view_as';

    public function handle(Request $request, Closure $next): Response
    {
        $real = $request->user();
        $cookie = (string) $request->cookie(self::COOKIE, '');

        if ($cookie === '' || ! $real) {
            return $next($request);
        }

        [$realId, $targetId] = array_pad(explode(':', $cookie, 2), 2, null);
        $target = $real->isSysadmin() && (int) $realId === $real->id ? User::with('roles')->find((int) $targetId) : null;
        if (! $target || ! $target->is_active || $target->isSysadmin()) {
            // Marca inválida o vencida: se ignora y se borra.
            return tap($next($request), fn ($response) => $response->headers->clearCookie(self::COOKIE));
        }

        // Salir de la vista y cerrar sesión siempre se permiten; el resto, solo lectura.
        if (! $request->isMethodSafe() && ! $request->routeIs('view_as.stop', 'logout')) {
            $message = 'Estás en modo «Ver como»: es solo para mirar, no se pueden hacer cambios.';

            return $request->expectsJson() && ! $request->header('X-Inertia')
                ? response()->json(['message' => $message], 403)
                : back()->with('error', $message);
        }

        Auth::setUser($target);
        $request->setUserResolver(fn () => $target);
        $request->attributes->set('view_as', true);

        try {
            return $next($request);
        } finally {
            // La identidad prestada vale solo para este pedido.
            // (también el resolvedor: AuthenticateSession guarda el hash de $request->user() al terminar y debe ser el real).
            Auth::setUser($real);
            $request->setUserResolver(fn () => $real);
        }
    }
}
