<?php

namespace App\Support;

use App\Models\KanbanCard;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Resumen de la mañana: qué tareas tiene pendientes cada persona (y, para quien gestiona al equipo, quién está atrasado).
 * Solo cuentan tarjetas asignadas a la persona, sin completar, de clientes activos que ella puede ver.
 */
class DailyDigest
{
    public const TZ = 'America/Argentina/Buenos_Aires';

    /** Después de esta hora ya no se manda el resumen del día (si el servidor estuvo caído, no llega a media tarde). */
    public const CUTOFF = '12:00';

    public static function enabled(): bool
    {
        return Settings::get('digest.enabled', '1') === '1';
    }

    public static function time(): string
    {
        $t = (string) Settings::get('digest.time', '07:00');

        return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $t) ? $t : '07:00';
    }

    /** ¿Toca mandar ahora? Desde la hora configurada hasta el mediodía, y sin fines de semana si así se eligió. */
    public static function due(?CarbonImmutable $now = null): bool
    {
        $now ??= CarbonImmutable::now(self::TZ);

        if (! self::enabled()) {
            return false;
        }
        if (Settings::get('digest.weekdays_only', '1') === '1' && $now->isWeekend()) {
            return false;
        }
        $hm = $now->format('H:i');

        return $hm >= self::time() && $hm < self::CUTOFF;
    }

    /**
     * Tareas pendientes de la persona, o null si no tiene ninguna (no se le manda nada).
     *
     * @return array{overdue: int, today: int, open: int, total: int, top: list<string>, client_id: ?int}|null
     */
    public static function forUser(User $user): ?array
    {
        if (! $user->can('content.view')) {
            return null;
        }

        $cards = KanbanCard::query()
            ->whereHas('assignees', fn ($q) => $q->whereKey($user->id))->whereNull('completed_at')
            ->whereHas('board.client', fn ($q) => $q->visibleTo($user)->where('is_active', true))
            ->with('board.client:id,business_name,trade_name')
            ->orderByRaw('due_date asc nulls last')->orderBy('id')->get();

        if ($cards->isEmpty()) {
            return null;
        }

        $overdue = $cards->filter(fn (KanbanCard $c) => $c->isOverdue())->count();
        $today = $cards->filter(fn (KanbanCard $c) => $c->due_date?->isToday())->count();

        return [
            'overdue' => $overdue,
            'today' => $today,
            'open' => $cards->count() - $overdue - $today,
            'total' => $cards->count(),
            // Lo más urgente primero: así el aviso dice qué hacer, no solo cuántas son.
            'top' => $cards->take(2)->map(fn (KanbanCard $c) => $c->title.' ('.$c->board->client->displayName().')')->all(),
            'client_id' => $cards->first()->board->client_id,
        ];
    }

    /**
     * Para Dirección: personas activas con tareas vencidas, de más a menos atrasadas.
     *
     * @return list<array{name: string, overdue: int}>
     */
    public static function overdueByPerson(): array
    {
        $rows = [];
        User::query()->where('is_active', true)->whereHas('assignedCards', fn ($q) => $q->whereNull('completed_at')->whereDate('due_date', '<', today()))
            ->get()->each(function (User $u) use (&$rows) {
                $n = KanbanCard::query()->whereHas('assignees', fn ($q) => $q->whereKey($u->id))->whereNull('completed_at')
                    ->whereDate('due_date', '<', today())->whereHas('board.client', fn ($q) => $q->where('is_active', true))->count();
                if ($n > 0) {
                    $rows[] = ['name' => $u->name, 'overdue' => $n];
                }
            });

        usort($rows, fn ($a, $b) => [$b['overdue'], $a['name']] <=> [$a['overdue'], $b['name']]);

        return $rows;
    }
}
