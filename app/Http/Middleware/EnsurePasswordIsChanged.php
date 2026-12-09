<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cuenta con contraseña temporal (alta sin correo): hasta que la cambie solo puede usar el Perfil,
 * las notificaciones y salir de la sesión.
 */
class EnsurePasswordIsChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || $request->attributes->get('view_as') || ! $user->must_change_password) {
            return $next($request);
        }

        if ($request->routeIs('profile.*', 'logout', 'notifications.*')) {
            return $next($request);
        }

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => 'Cambiá tu contraseña temporal para continuar.'], 423);
        }

        return redirect()->route('profile.edit')->with('error', 'Tu contraseña es temporal: elegí una nueva para seguir usando Agency OS.');
    }
}
