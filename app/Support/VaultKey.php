<?php

namespace App\Support;

use Illuminate\Contracts\Encryption\Encrypter as EncrypterContract;
use Illuminate\Encryption\Encrypter;

/**
 * Clave propia de la bóveda (VAULT_KEY), separada de APP_KEY. Si no está configurada se usa APP_KEY como siempre.
 * Cuando está configurada, lo nuevo se cifra con ella y lo viejo (cifrado con APP_KEY) se sigue leyendo
 * hasta correr `php artisan vault:rekey`.
 */
class VaultKey
{
    public static function configured(): bool
    {
        return trim((string) config('laia.vault_key')) !== '';
    }

    /** Con la que se cifra lo nuevo. */
    public static function primary(): EncrypterContract
    {
        return self::configured() ? self::fromConfig() : self::legacy();
    }

    /** La de siempre (APP_KEY): sirve para leer lo guardado antes de tener VAULT_KEY. */
    public static function legacy(): EncrypterContract
    {
        return app('encrypter');
    }

    public static function generate(): string
    {
        return 'base64:'.base64_encode(Encrypter::generateKey((string) config('app.cipher')));
    }

    private static function fromConfig(): EncrypterContract
    {
        $key = trim((string) config('laia.vault_key'));
        $raw = str_starts_with($key, 'base64:') ? base64_decode(substr($key, 7), true) : $key;

        if ($raw === false || ! Encrypter::supported($raw, (string) config('app.cipher'))) {
            throw new \RuntimeException('VAULT_KEY no es válida: generá una con «php artisan vault:generate-key».');
        }

        return new Encrypter($raw, (string) config('app.cipher'));
    }
}
