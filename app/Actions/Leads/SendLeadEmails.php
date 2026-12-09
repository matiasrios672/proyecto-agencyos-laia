<?php

namespace App\Actions\Leads;

use App\Enums\LeadStatus;
use App\Mail\LeadMail;
use App\Models\Lead;
use App\Models\LeadContact;
use App\Models\User;
use App\Support\LeadMessage;
use App\Support\MailTemplates;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/** Encola el correo a los leads elegidos, respetando bajas, repetidos y el límite diario. */
class SendLeadEmails
{
    public static function dailyLimit(): int
    {
        return max(0, (int) Settings::get('leads.daily_email_limit', '50'));
    }

    public static function remainingToday(): int
    {
        $sent = LeadContact::where('channel', 'email')->where('created_at', '>=', now()->startOfDay())->count();

        return max(0, self::dailyLimit() - $sent);
    }

    /**
     * @param  array<int>  $leadIds
     * @param  array<string, mixed>  $campaign
     * @return array{sent: int, excluded: int, over_limit: int}
     */
    public function handle(array $leadIds, array $campaign, User $actor): array
    {
        if (! MailTemplates::enabled('lead.outreach')) {
            throw ValidationException::withMessages(['send' => 'El correo a leads está desactivado en Administración → Plantillas de correo.']);
        }

        [$queue, $result] = DB::transaction(function () use ($leadIds, $campaign, $actor) {
            // Bloqueo de filas: dos clics (o dos personas) no mandan el mismo correo dos veces.
            $leads = Lead::whereIn('id', $leadIds)->orderBy('id')->lockForUpdate()->get();

            $recent = LeadContact::where('channel', 'email')->whereIn('lead_id', $leads->pluck('id'))
                ->where('created_at', '>=', now()->subDay())->pluck('lead_id')->flip();

            $eligible = $leads->filter(fn (Lead $l) => $l->email && ! $l->unsubscribed_at && ! isset($recent[$l->id]))->values();
            $queue = $eligible->take(self::remainingToday());

            foreach ($queue as $lead) {
                $lead->contacts()->create([
                    'channel' => 'email',
                    'subject' => mb_substr(LeadMessage::personalize($campaign['subject'], $lead), 0, 200),
                    'user_id' => $actor->id,
                ]);
                $this->markContacted($lead);
            }

            return [$queue, [
                'sent' => $queue->count(),
                'excluded' => count($leadIds) - $eligible->count(),
                'over_limit' => $eligible->count() - $queue->count(),
            ]];
        });

        foreach ($queue as $i => $lead) {
            Mail::to($lead->email)->later(now()->addSeconds($i * (int) config('leads.spacing_seconds')), new LeadMail($lead->id, $campaign));
        }

        activity('leads')->causedBy($actor)->withProperties($result)->log('Correo enviado a leads');

        return $result;
    }

    public function markContacted(Lead $lead): void
    {
        $lead->forceFill([
            'last_contacted_at' => now(),
            'status' => $lead->status === LeadStatus::Nuevo ? LeadStatus::Contactado : $lead->status,
        ])->save();
    }
}
