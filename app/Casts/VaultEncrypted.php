<?php

namespace App\Casts;

use App\Support\VaultKey;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;

/** Texto cifrado con la clave de la bóveda (VAULT_KEY, o APP_KEY si todavía no hay). Lee también lo cifrado con APP_KEY. */
class VaultEncrypted implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null ? null : self::decrypt($value);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null ? null : VaultKey::primary()->encryptString((string) $value);
    }

    public static function decrypt(string $payload): string
    {
        try {
            return VaultKey::primary()->decryptString($payload);
        } catch (DecryptException $e) {
            if (! VaultKey::configured()) {
                throw $e;
            }

            return VaultKey::legacy()->decryptString($payload);
        }
    }
}
