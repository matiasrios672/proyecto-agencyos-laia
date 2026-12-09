<?php

namespace App\Listeners;

use App\Models\User;
use App\Support\NotificationPrefs;
use App\Support\Push;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Support\Facades\Log;

/**
 * Punto único de los avisos internos al preparar cada canal:
 *  - 'database': dispara el push (independiente de la campana) y,
 *  - 'database' / 'broadcast': corta el canal si la persona apagó la campana para esa categoría.
 * Las notificaciones ya viajan por la cola, así que el envío del push corre en el worker.
 */
class SendPushForNotification
{
    public function handle(NotificationSending $event): ?bool
    {
        if (! $event->notifiable instanceof User || ! in_array($event->channel, ['database', 'broadcast'], true)) {
            return null;
        }

        if ($event->channel === 'database') {
            $this->push($event);
        }

        return NotificationPrefs::wants($event->notifiable, NotificationPrefs::categoryFor($event->notification), 'bell') ? null : false;
    }

    private function push(NotificationSending $event): void
    {
        if (! Push::enabled()) {
            return;
        }

        $n = $event->notification;
        $data = method_exists($n, 'toDatabase') ? $n->toDatabase($event->notifiable) : (method_exists($n, 'toArray') ? $n->toArray($event->notifiable) : []);
        if (! isset($data['title'])) {
            return;
        }

        try {
            Push::send($event->notifiable, [
                'title' => $data['title'],
                'body' => $data['body'] ?? '',
                'url' => $data['url'] ?? null,
                'tag' => $n->id,
            ], Push::categoryFor($n));
        } catch (\Throwable $e) {
            Log::warning('Push: no se pudo enviar el aviso: '.$e->getMessage());
        }
    }
}
