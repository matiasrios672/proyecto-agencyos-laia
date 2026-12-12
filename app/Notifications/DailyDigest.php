<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/** Resumen de la mañana: tus tareas pendientes. */
class DailyDigest extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param array{overdue: int, today: int, open: int, total: int, top: list<string>, client_id: ?int} $digest */
    public function __construct(private readonly array $digest, private readonly string $firstName) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $d = $this->digest;
        $parts = array_filter([
            $d['overdue'] > 0 ? $d['overdue'].($d['overdue'] === 1 ? ' vencida' : ' vencidas') : null,
            $d['today'] > 0 ? $d['today'].($d['today'] === 1 ? ' para hoy' : ' para hoy') : null,
            $d['open'] > 0 ? $d['open'].($d['open'] === 1 ? ' en curso' : ' en curso') : null,
        ]);

        return [
            'icon' => 'bell',
            'title' => "Buen día, {$this->firstName}: tenés {$d['total']} ".($d['total'] === 1 ? 'tarea pendiente' : 'tareas pendientes'),
            'body' => implode(' · ', $parts).($d['top'] !== [] ? '. Primero: '.implode(' y ', $d['top']).'.' : '.'),
            'url' => '/mis-tareas',
        ];
    }
}
