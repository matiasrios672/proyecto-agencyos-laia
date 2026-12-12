<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Notifications\DailyDigest;
use App\Notifications\TeamOverdueDigest;
use App\Support\DailyDigest as Digest;
use App\Support\Settings;
use Illuminate\Console\Command;

/**
 * Resumen de la mañana por push (y campana): a cada persona sus tareas pendientes y a Dirección quién viene atrasado.
 * Corre cada 10 minutos y manda una sola vez por día a cada persona, desde la hora configurada hasta el mediodía:
 * si el servidor estuvo caído a las 7, lo manda apenas vuelve.
 */
class MorningDigestCommand extends Command
{
    protected $signature = 'agenda:morning-digest {--force : Ignora la hora y el fin de semana} {--user= : Solo para esta persona (id)} {--dry-run : Muestra a quién le llegaría, sin enviar}';

    protected $description = 'Envía el resumen de tareas pendientes de la mañana.';

    public function handle(): int
    {
        if (! $this->option('force') && ! Digest::due()) {
            return self::SUCCESS;
        }

        $dry = (bool) $this->option('dry-run');
        $sent = 0;
        $team = [];

        User::query()->where('is_active', true)->whereNotNull('password')
            ->when($this->option('user'), fn ($q, $id) => $q->whereKey($id))
            ->where(fn ($q) => $this->option('force') ? $q : $q->whereNull('digest_sent_on')->orWhereDate('digest_sent_on', '<', today()))
            ->each(function (User $user) use ($dry, &$sent) {
                $digest = Digest::forUser($user);
                if ($digest === null) {
                    return;
                }
                $this->line(($dry ? '[prueba] ' : '').$user->name.': '.$digest['total'].' pendientes ('.$digest['overdue'].' vencidas)');
                if (! $dry) {
                    $user->notify(new DailyDigest($digest, explode(' ', trim($user->name))[0]));
                    $user->forceFill(['digest_sent_on' => today()])->saveQuietly();
                }
                $sent++;
            });

        // Reporte para Dirección: se manda una vez por día (la primera corrida), con lo vencido hasta ahora.
        if (Settings::get('digest.team_report', '1') === '1') {
            $team = Digest::overdueByPerson();
            if ($team !== []) {
                User::query()->where('is_active', true)->whereNotNull('password')
                    ->when($this->option('user'), fn ($q, $id) => $q->whereKey($id))
                    ->get()->filter(fn (User $u) => $u->can('employees.view') && $u->can('content.view'))
                    ->each(function (User $boss) use ($team, $dry) {
                        if (! $dry && ! $this->option('force') && $boss->digest_team_sent_on?->isToday()) {
                            return;
                        }
                        $this->line(($dry ? '[prueba] ' : '').'Reporte de atrasos para '.$boss->name);
                        if (! $dry) {
                            $boss->notify(new TeamOverdueDigest($team));
                            $boss->forceFill(['digest_team_sent_on' => today()])->saveQuietly();
                        }
                    });
            }
        }

        $this->info(($dry ? 'Llegaría a ' : 'Enviados: ').$sent.' resumen(es).');

        return self::SUCCESS;
    }
}
