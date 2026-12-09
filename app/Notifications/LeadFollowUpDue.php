<?php

namespace App\Notifications;

use App\Models\Lead;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/** Aviso interno: hoy toca hacer el seguimiento de un lead. */
class LeadFollowUpDue extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly Lead $lead) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $note = $this->lead->follow_up_note ? ' · '.$this->lead->follow_up_note : '';

        return [
            'icon' => 'bell',
            'title' => 'Seguimiento de lead',
            'body' => "Hoy toca contactar a {$this->lead->name}{$note}.",
            'url' => '/leads?q='.rawurlencode($this->lead->name),
        ];
    }
}
