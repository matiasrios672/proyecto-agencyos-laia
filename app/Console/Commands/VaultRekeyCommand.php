<?php

namespace App\Console\Commands;

use App\Casts\VaultEncrypted;
use App\Support\VaultKey;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class VaultRekeyCommand extends Command
{
    protected $signature = 'vault:rekey {--dry-run : Solo comprueba que todo se puede leer, sin escribir}';

    protected $description = 'Re-cifra toda la bóveda con VAULT_KEY (lo que estaba cifrado con APP_KEY pasa a la clave propia).';

    public function handle(): int
    {
        if (! VaultKey::configured()) {
            $this->error('Falta VAULT_KEY. Generala con «php artisan vault:generate-key» y agregala al entorno.');

            return self::FAILURE;
        }

        $primary = VaultKey::primary();
        $rows = DB::table('vault_items')->get(['id', 'secret', 'notes']);
        $changed = 0;
        $unreadable = [];

        foreach ($rows as $row) {
            $update = [];
            foreach (['secret', 'notes'] as $field) {
                if ($row->{$field} === null) {
                    continue;
                }
                try {
                    $plain = VaultEncrypted::decrypt($row->{$field});
                } catch (\Throwable) {
                    $unreadable[] = "#{$row->id}.{$field}";

                    continue;
                }
                // Ya está con la clave propia: no se toca.
                try {
                    $primary->decryptString($row->{$field});

                    continue;
                } catch (\Throwable) {
                    $update[$field] = $primary->encryptString($plain);
                }
            }
            if ($update !== [] && ! $this->option('dry-run')) {
                DB::table('vault_items')->where('id', $row->id)->update($update);
            }
            $changed += $update === [] ? 0 : 1;
        }

        if ($unreadable !== []) {
            $this->error('No se pudieron descifrar: '.implode(', ', $unreadable).'. No se tocaron.');
        }
        $this->info(($this->option('dry-run') ? 'Pendientes de re-cifrar: ' : 'Re-cifrados: ').$changed.' de '.$rows->count().' credenciales.');

        if (! $this->option('dry-run') && $changed > 0) {
            activity('vault')->event('rekey')->withProperties(['items' => $changed])->log('Bóveda re-cifrada con VAULT_KEY');
        }

        return $unreadable === [] ? self::SUCCESS : self::FAILURE;
    }
}
