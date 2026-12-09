<?php

namespace App\Notifications;

use App\Models\Lead;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/** Aviso interno: alguien completó el formulario de la web. */
class NewWebLead extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly Lead $lead, private readonly bool $returning = false) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'icon' => 'bell',
            'title' => $this->returning ? 'Un lead volvió a escribir desde la web' : 'Nuevo lead desde la web',
            'body' => $this->lead->name.($this->lead->industry ? " · {$this->lead->industry}" : '').'. Entró por el formulario del sitio.',
            'url' => '/leads?q='.rawurlencode($this->lead->name),
        ];
    }
}
