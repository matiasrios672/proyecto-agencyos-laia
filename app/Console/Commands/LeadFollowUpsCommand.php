<?php

namespace App\Console\Commands;

use App\Models\Lead;
use App\Models\User;
use App\Notifications\LeadFollowUpDue;
use Illuminate\Console\Command;

/** Avisa (campanita y push) de los seguimientos de leads que vencen hoy o quedaron atrasados. */
class LeadFollowUpsCommand extends Command
{
    protected $signature = 'leads:follow-ups';

    protected $description = 'Notifica los seguimientos de leads que toca hacer hoy.';

    public function handle(): int
    {
        $sent = 0;

        // Solo leads vivos (sin baja, que no sean ya cliente ni estén descartados) y con responsable activo.
        Lead::query()
            ->whereNotNull('follow_up_at')->whereDate('follow_up_at', '<=', today())
            ->whereNotNull('follow_up_user_id')->whereNull('unsubscribed_at')
            ->whereNotIn('status', ['cliente', 'descartado'])
            ->where(fn ($q) => $q->whereNull('follow_up_notified_on')->orWhereDate('follow_up_notified_on', '<', today()))
            ->with('followUpUser')
            ->each(function (Lead $lead) use (&$sent) {
                $user = $lead->followUpUser;
                if ($user instanceof User && $user->is_active && $user->can('leads.view')) {
                    $user->notify(new LeadFollowUpDue($lead));
                    $lead->forceFill(['follow_up_notified_on' => today()])->save();
                    $sent++;
                }
            });

        $this->info("Seguimientos avisados: {$sent}");

        return self::SUCCESS;
    }
}
