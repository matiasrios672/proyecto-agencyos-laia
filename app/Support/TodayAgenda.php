<?php

namespace App\Support;

use App\Enums\QuoteStatus;
use App\Models\Invoice;
use App\Models\KanbanCard;
use App\Models\Lead;
use App\Models\Quote;
use App\Models\User;

/** "Qué me toca hoy": lo accionable de la persona, solo con lo que sus permisos le dejan ver. */
class TodayAgenda
{
    /** @return array<int, array{key: string, title: string, count: int, href: string, tone: string, items: array<int, array{label: string, sub: string|null, href: string}>}> */
    public static function for(User $user): array
    {
        $sections = [];

        if ($user->can('content.view')) {
            $cards = KanbanCard::query()
                ->whereHas('assignees', fn ($q) => $q->whereKey($user->id))->whereNull('completed_at')
                ->whereNotNull('due_date')->whereDate('due_date', '<=', today())
                ->whereHas('board.client', fn ($q) => $q->visibleTo($user)->where('is_active', true))
                ->with('board.client:id,business_name,trade_name')->orderBy('due_date')->get();

            $sections[] = self::section('tasks', 'Tareas para hoy o vencidas', $cards->count(), '/mis-tareas', $cards->contains(fn (KanbanCard $c) => $c->isOverdue()) ? 'danger' : 'warning',
                $cards->take(5)->map(fn (KanbanCard $c) => [
                    'label' => $c->title,
                    'sub' => $c->board->client->displayName().($c->isOverdue() ? ' · vencida' : ' · hoy'),
                    'href' => "/clientes/{$c->board->client->id}/tablero",
                ])->all());
        }

        if ($user->can('finance.view')) {
            $overdue = Invoice::overdue()->with('client:id,business_name,trade_name')->orderBy('due_date')->get();
            $sections[] = self::section('invoices', 'Cobros vencidos', $overdue->count(), '/cobros?vista=avisos', 'danger',
                $overdue->take(5)->map(fn (Invoice $i) => [
                    'label' => $i->client?->displayName() ?? 'Cliente',
                    'sub' => "Venció el {$i->due_date->format('d/m')}",
                    'href' => '/cobros?vista=avisos',
                ])->all());
        }

        if ($user->can('quotes.view')) {
            $waiting = Quote::query()->where('status', QuoteStatus::Enviado->value)
                ->where('sent_at', '<=', now()->subDays(5))->orderBy('sent_at')->get();
            $sections[] = self::section('quotes', 'Presupuestos sin respuesta (+5 días)', $waiting->count(), '/presupuestos', 'warning',
                $waiting->take(5)->map(fn (Quote $q) => [
                    'label' => "{$q->number} · ".($q->prospect_name ?: ($q->client?->displayName() ?? 'Cliente')),
                    'sub' => 'Enviado el '.$q->sent_at->format('d/m'),
                    'href' => "/presupuestos/{$q->id}",
                ])->all());
        }

        if ($user->can('leads.view')) {
            $due = Lead::query()->where('follow_up_user_id', $user->id)
                ->whereNotNull('follow_up_at')->whereDate('follow_up_at', '<=', today())
                ->whereNotIn('status', ['cliente', 'descartado'])->whereNull('unsubscribed_at')
                ->orderBy('follow_up_at')->get();
            $sections[] = self::section('leads', 'Seguimientos de leads', $due->count(), '/leads', 'primary',
                $due->take(5)->map(fn (Lead $l) => [
                    'label' => $l->name,
                    'sub' => $l->follow_up_note ?: 'Toca contactarlo',
                    'href' => '/leads?q='.rawurlencode($l->name),
                ])->all());
        }

        $unread = $user->unreadNotifications()->count();
        if ($unread > 0) {
            $sections[] = self::section('unread', 'Avisos sin leer', $unread, '/', 'primary', []);
        }

        // Solo se muestra lo que tiene algo pendiente.
        return array_values(array_filter($sections, fn (array $s) => $s['count'] > 0));
    }

    private static function section(string $key, string $title, int $count, string $href, string $tone, array $items): array
    {
        return compact('key', 'title', 'count', 'href', 'tone', 'items');
    }
}
