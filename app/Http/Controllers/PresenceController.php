<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Quién está en línea. Cada pestaña abierta manda un latido cada ~30 s; quien no latió en los últimos 90 s figura
 * como desconectado. No depende de WebSockets, así que funciona igual aunque el tiempo real esté apagado.
 */
class PresenceController extends Controller
{
    public const ONLINE_SECONDS = 90;

    /** Marca a la persona como activa. En «Ver como» el pedido ni llega acá (es de escritura y ese modo es solo lectura). */
    public function beat(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user->last_seen_at === null || $user->last_seen_at->diffInSeconds(now()) >= 20) {
            // Directo a la base: no es un cambio de datos que auditar ni debe tocar updated_at.
            User::whereKey($user->id)->toBase()->update(['last_seen_at' => now()]);
        }

        return $this->list($request);
    }

    public function index(Request $request): JsonResponse
    {
        return $this->list($request);
    }

    private function list(Request $request): JsonResponse
    {
        $limit = now()->subSeconds(self::ONLINE_SECONDS);

        $users = User::where('is_active', true)->orderBy('name')->get(['id', 'name', 'job_title', 'last_seen_at'])
            ->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'job_title' => $u->job_title,
                // El propio usuario siempre se ve en línea mientras esté usando la app.
                'online' => $u->id === $request->user()->id || ($u->last_seen_at !== null && $u->last_seen_at->gte($limit)),
                'last_seen_at' => $u->last_seen_at?->toIso8601String(),
            ])
            ->sortBy([['online', 'desc'], ['last_seen_at', 'desc'], ['name', 'asc']])->values();

        return response()->json(['users' => $users, 'me' => $request->user()->id]);
    }
}
