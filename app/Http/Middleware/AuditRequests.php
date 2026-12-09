<?php

namespace App\Http\Middleware;

use App\Support\Audit;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bitácora de acciones: todo pedido que cambia datos (o que descarga/revela algo sensible) queda registrado
 * con quién, desde dónde, qué ruta, con qué datos (sin contraseñas ni textos enormes) y cómo terminó.
 */
class AuditRequests
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if (! Audit::shouldLog($request)) {
            return;
        }

        try {
            Audit::request($request, $response->getStatusCode());
        } catch (\Throwable $e) {
            report($e); // La auditoría nunca debe romper una acción del usuario.
        }
    }
}
