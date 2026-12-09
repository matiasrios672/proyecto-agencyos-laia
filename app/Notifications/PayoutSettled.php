<?php

namespace App\Notifications;

use App\Models\TeamPayout;
use App\Notifications\Concerns\SendsTemplateMail;
use App\Support\MailTemplates;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class PayoutSettled extends Notification implements ShouldQueue
{
    use Queueable, SendsTemplateMail;

    public function __construct(private readonly TeamPayout $payout) {}

    public function via(object $notifiable): array
    {
        return ['database', 'broadcast', ...$this->mailChannels($notifiable)];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'icon' => 'wallet',
            'title' => 'Liquidación pagada',
            'body' => 'Te liquidaron '.Money::format($this->payout->amount, $this->payout->currency).'.',
            'url' => '/liquidaciones',
        ];
    }

    protected function templateKey(): string
    {
        return 'finance.payout_settled';
    }

    protected function templateVars(object $notifiable): array
    {
        return [
            'nombre' => $notifiable->name,
            'importe' => Money::format($this->payout->amount, $this->payout->currency),
            'ficha' => MailTemplates::detail(['Importe liquidado' => Money::format($this->payout->amount, $this->payout->currency), 'Fecha de pago' => ($this->payout->settled_at ?? now())->locale('es')->translatedFormat('j \\d\\e F \\d\\e Y'), 'Nota' => $this->payout->settlement_note, 'Estado' => 'Pagada']),
            'url' => url('/liquidaciones'),
        ];
    }
}
