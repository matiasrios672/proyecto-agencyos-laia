<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\NearestCity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Quién está conectado, con estados que reflejan lo que pasa de verdad:
 *  · Activo: pestaña a la vista y con interacción (clic, tecla, toque) en los últimos minutos.
 *  · Ausente: la app está abierta pero sin tocarla, o en segundo plano.
 *  · Desconectado: sin señales de vida (cerró la app, perdió conexión) o cerró sesión.
 * Cada pestaña manda un latido cada ~25 s; al cerrarla avisa al instante. No depende de WebSockets.
 */
class PresenceController extends Controller
{
    /** Un latido de más de esto sin repetirse = desconectado (con margen para pestañas en segundo plano, que el navegador frena). */
    public const ONLINE_SECONDS = 150;

    /** Sin interacción durante este tiempo, aunque la pestaña esté abierta, figura como ausente. */
    public const IDLE_SECONDS = 180;

    public function beat(Request $request): JsonResponse
    {
        $user = $request->user();
        $active = $request->boolean('active');

        $changes = [];
        if ($user->last_seen_at === null || $user->last_seen_at->diffInSeconds(now()) >= 10) {
            $changes['last_seen_at'] = now();
        }
        if ($active && ($user->last_active_at === null || $user->last_active_at->diffInSeconds(now()) >= 10)) {
            $changes['last_active_at'] = now();
        }
        if ($changes !== []) {
            // Directo a la base: no es un cambio de datos que auditar ni debe tocar updated_at.
            User::whereKey($user->id)->toBase()->update($changes);
        }

        return $this->list($request);
    }

    /** La pestaña se cerró: desconectado ya, sin esperar a que venza el latido. */
    public function leave(Request $request): JsonResponse
    {
        User::whereKey($request->user()->id)->toBase()->update(['last_seen_at' => null, 'last_active_at' => null]);

        return response()->json(['ok' => true]);
    }

    public function index(Request $request): JsonResponse
    {
        return $this->list($request);
    }

    /** @return 'active'|'away'|'offline' */
    public static function stateOf(User $u, bool $isMe = false): string
    {
        $seen = $u->last_seen_at !== null && $u->last_seen_at->gte(now()->subSeconds(self::ONLINE_SECONDS));
        if (! $seen && ! $isMe) {
            return 'offline';
        }

        return $u->last_active_at !== null && $u->last_active_at->gte(now()->subSeconds(self::IDLE_SECONDS)) ? 'active' : 'away';
    }

    private function list(Request $request): JsonResponse
    {
        $viewer = $request->user();
        // Estado (activo / ausente / desconectado), última vez y ubicación del equipo: solo con employees.presence
        // (el CEO y quien el Desarrollador habilite), y nunca incluye al Desarrollador. Los demás reciben únicamente su propio estado, para que el latido siga funcionando.
        $seesTeam = $viewer->can('employees.presence');

        $order = ['active' => 0, 'away' => 1, 'offline' => 2];

        $users = User::where('is_active', true)->when(! $seesTeam, fn ($q) => $q->whereKey($viewer->id))
            // El Desarrollador es invisible para el resto: ni estado, ni «última vez», ni ubicación (aunque tengan employees.presence).
            ->when(! $viewer->isSysadmin(), fn ($q) => $q->whereDoesntHave('roles', fn ($r) => $r->where('name', 'sysadmin')))->orderBy('name')->get()
            ->map(function (User $u) use ($viewer, $seesTeam) {
                $isMe = $u->id === $viewer->id;
                $state = self::stateOf($u, $isMe);

                return [
                    'id' => $u->id,
                    'name' => $u->name,
                    'job_title' => $u->job_title,
                    'state' => $state,
                    'online' => $state !== 'offline',
                    'last_seen_at' => $u->last_seen_at?->toIso8601String(),
                    'last_active_at' => $u->last_active_at?->toIso8601String(),
                    'location' => $u->geo_enabled && ($isMe || $seesTeam) ? self::place($u) : null,
                ];
            })
            ->sortBy(fn ($u) => [$order[$u['state']], -($u['last_seen_at'] ? strtotime($u['last_seen_at']) : 0), $u['name']])->values();

        return response()->json(['users' => $users, 'me' => $viewer->id, 'can_see_team' => $seesTeam]);
    }

    /**
     * «Paraná, Entre Ríos» a partir de las coordenadas. La zona horaria NO sirve para nombrar la ciudad:
     * «America/Argentina/Cordoba» la usa medio país. Solo se usa como respaldo para el país.
     */
    public static function place(User $u): ?array
    {
        if ($u->geo_lat === null || $u->geo_timezone === null) {
            return null;
        }

        $city = NearestCity::find((float) $u->geo_lat, (float) $u->geo_lng);
        $cc = $city['country'] ?? (@timezone_location_get(new \DateTimeZone($u->geo_timezone))['country_code'] ?? null);
        $country = $cc && $cc !== '??' && class_exists(\Locale::class) ? \Locale::getDisplayRegion('-'.$cc, 'es') : null;
        // Dentro de Argentina se muestra la provincia; afuera, el país.
        $label = implode(', ', array_filter([$city['name'] ?? null, ($city['region'] ?? '') ?: $country]));

        return [
            'label' => $label ?: 'Ubicación en el mapa',
            'timezone' => $u->geo_timezone,
            'map_url' => 'https://www.openstreetmap.org/?mlat='.(float) $u->geo_lat.'&mlon='.(float) $u->geo_lng.'#map=11/'.(float) $u->geo_lat.'/'.(float) $u->geo_lng,
            'at' => $u->geo_at?->toIso8601String(),
        ];
    }
}
