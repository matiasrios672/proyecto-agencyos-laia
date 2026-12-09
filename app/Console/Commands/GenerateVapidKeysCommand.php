<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Minishlink\WebPush\VAPID;

class GenerateVapidKeysCommand extends Command
{
    protected $signature = 'agency:vapid';

    protected $description = 'Genera el par de claves VAPID para los avisos push (se cargan como variables de entorno).';

    public function handle(): int
    {
        $keys = VAPID::createVapidKeys();

        $this->line('VAPID_PUBLIC_KEY='.$keys['publicKey']);
        $this->line('VAPID_PRIVATE_KEY='.$keys['privateKey']);
        $this->warn('Guardalas en un gestor de contraseñas: si las cambiás, todos tienen que volver a activar los avisos.');

        return self::SUCCESS;
    }
}
