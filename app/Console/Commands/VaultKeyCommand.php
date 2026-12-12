<?php

namespace App\Console\Commands;

use App\Support\VaultKey;
use Illuminate\Console\Command;

class VaultKeyCommand extends Command
{
    protected $signature = 'vault:generate-key';

    protected $description = 'Genera una clave nueva para la bóveda (VAULT_KEY). No la guarda: copiala al entorno y a un gestor de contraseñas fuera del servidor.';

    public function handle(): int
    {
        $this->line(VaultKey::generate());
        $this->newLine();
        $this->warn('Guardala en un gestor de contraseñas FUERA del servidor. Si se pierde, las credenciales de la bóveda no se pueden recuperar.');
        $this->line('Después de agregarla como VAULT_KEY, corré «php artisan vault:rekey» para re-cifrar lo ya guardado.');

        return self::SUCCESS;
    }
}
