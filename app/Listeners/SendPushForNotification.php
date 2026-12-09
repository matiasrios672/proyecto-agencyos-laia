<?php

namespace App\Listeners;

use App\Models\User;
use App\Support\Push;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\Events\NotificationSent;

/** Toda notificación interna (campanita) también sale como aviso push a los dispositivos de la persona. */
class SendPushForNotification implements ShouldQueue
{
    public function handle(NotificationSent $event): void
    {
        if ($event->channel !== 'database' || ! $event->notifiable instanceof User || ! Push::enabled()) {
            return;
        }

        $data = $event->response instanceof DatabaseNotification ? $event->response->data : [];
        if (! isset($data['title'])) {
            return;
        }

        Push::send($event->notifiable, [
            'title' => $data['title'],
            'body' => $data['body'] ?? '',
            'url' => $data['url'] ?? null,
            'tag' => $event->response->id,
        ], Push::categoryFor($event->notification));
    }
}
