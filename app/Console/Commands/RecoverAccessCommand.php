<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\TwoFactor;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Cuenta de emergencia: el Desarrollador recupera el acceso de un CEO bloqueado (2FA perdido, clave olvidada)
 * desde el servidor. Queda en la auditoría como hecho por consola. La clave nueva se muestra una sola vez y
 * la persona debe cambiarla al entrar.
 */
class RecoverAccessCommand extends Command
{
    protected $signature = 'agency:recover-access {email : Email de la persona} {--reset-2fa : Quita la verificación en dos pasos} {--new-password : Genera una contraseña temporal}';

    protected $description = 'Recupera el acceso de una cuenta bloqueada: restablece el 2FA y/o genera una contraseña temporal.';

    public function handle(TwoFactor $twoFactor): int
    {
        $user = User::where('email', mb_strtolower(trim((string) $this->argument('email'))))->first();
        if (! $user) {
            $this->error('No hay ninguna cuenta con ese email.');

            return self::FAILURE;
        }
        if (! $this->option('reset-2fa') && ! $this->option('new-password')) {
            $this->error('Indicá qué hacer: --reset-2fa y/o --new-password.');

            return self::INVALID;
        }

        $actions = [];
        if ($this->option('reset-2fa')) {
            $twoFactor->disable($user);
            $actions[] = 'verificación en dos pasos restablecida';
        }
        if ($this->option('new-password')) {
            $plain = Str::password(16, symbols: false);
            $user->forceFill(['password' => Hash::make($plain), 'remember_token' => null, 'must_change_password' => true])->save();
            $actions[] = 'contraseña temporal generada';
            $this->warn("Contraseña temporal (se muestra una sola vez): {$plain}");
        }

        activity('security')->performedOn($user)->withProperties(['via' => 'consola'])
            ->log('Acceso recuperado desde el servidor: '.implode(' y ', $actions));
        $this->info("Listo para {$user->email}: ".implode(' y ', $actions).'.');

        return self::SUCCESS;
    }
}
