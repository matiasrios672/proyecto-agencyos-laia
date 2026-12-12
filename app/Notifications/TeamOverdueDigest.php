<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/** Para Dirección: quién del equipo tiene tareas vencidas. No dice si la persona está conectada, solo lo que tiene atrasado. */
class TeamOverdueDigest extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param list<array{name: string, overdue: int}> $people */
    public function __construct(private readonly array $people) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $n = count($this->people);
        $list = collect($this->people)->take(4)->map(fn ($p) => "{$p['name']} ({$p['overdue']})")->implode(', ');
        $more = $n > 4 ? ' y '.($n - 4).' más' : '';

        return [
            'icon' => 'bell',
            'title' => $n === 1 ? '1 persona con tareas vencidas' : "{$n} personas con tareas vencidas",
            'body' => $list.$more.'.',
            'url' => '/clientes',
        ];
    }
}
