<?php

namespace App\Support;

use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * Verificación mínima de WebAuthn para passkeys (huella, rostro, PIN del dispositivo, llave de seguridad).
 *
 * Alcance deliberado: sin attestation (la persona ya está autenticada al registrar), algoritmos ES256 y RS256,
 * y verificación del usuario (biometría/PIN) siempre exigida. La clave pública la entrega el navegador en formato SPKI.
 */
class WebAuthn
{
    public const SESSION_KEY = 'webauthn.challenge';

    public const ALGORITHMS = [-7, -257];

    public static function b64uDecode(string $value): string
    {
        $raw = base64_decode(strtr($value, '-_', '+/').str_repeat('=', (4 - strlen($value) % 4) % 4), true);
        if ($raw === false) {
            throw new InvalidArgumentException('Datos de passkey inválidos.');
        }

        return $raw;
    }

    public static function b64uEncode(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    /** Genera un desafío de un solo uso (vence en 5 minutos) y lo deja en sesión. */
    public function challenge(Request $request, string $purpose): string
    {
        $challenge = self::b64uEncode(random_bytes(32));
        $request->session()->put(self::SESSION_KEY, ['value' => $challenge, 'purpose' => $purpose, 'expires_at' => now()->addMinutes(5)->timestamp]);

        return $challenge;
    }

    public function rpId(Request $request): string
    {
        return $request->getHost();
    }

    /**
     * Valida clientDataJSON contra el desafío en sesión (que se consume) y devuelve los bytes crudos para el hash.
     *
     * @throws InvalidArgumentException
     */
    public function checkClientData(Request $request, string $clientDataB64, string $type, string $purpose): string
    {
        $stored = $request->session()->pull(self::SESSION_KEY);
        if (! is_array($stored) || $stored['purpose'] !== $purpose || $stored['expires_at'] < now()->timestamp) {
            throw new InvalidArgumentException('La verificación venció. Probá de nuevo.');
        }

        $raw = self::b64uDecode($clientDataB64);
        $data = json_decode($raw, true);
        if (! is_array($data)
            || ($data['type'] ?? null) !== $type
            || ! hash_equals($stored['value'], (string) ($data['challenge'] ?? ''))
            || ($data['origin'] ?? null) !== $request->getSchemeAndHttpHost()) {
            throw new InvalidArgumentException('La verificación no coincide con este sitio.');
        }

        return $raw;
    }

    /**
     * Parsea authenticatorData, comprueba el sitio (rpIdHash) y que la persona se verificó (presencia + biometría/PIN).
     *
     * @return array{sign_count: int, credential_id: ?string}
     *
     * @throws InvalidArgumentException
     */
    public function checkAuthData(Request $request, string $authDataB64, bool $attested): array
    {
        $auth = self::b64uDecode($authDataB64);
        if (strlen($auth) < 37 || ! hash_equals(hash('sha256', $this->rpId($request), true), substr($auth, 0, 32))) {
            throw new InvalidArgumentException('La verificación no coincide con este sitio.');
        }

        $flags = ord($auth[32]);
        if (($flags & 0x01) === 0 || ($flags & 0x04) === 0) {
            throw new InvalidArgumentException('No se pudo verificar tu identidad en el dispositivo.');
        }

        $credentialId = null;
        if ($attested) {
            // flags bit 6: datos de credencial adjuntos → aaguid (16) + largo (2) + id.
            if (($flags & 0x40) === 0 || strlen($auth) < 55) {
                throw new InvalidArgumentException('Datos de passkey inválidos.');
            }
            $len = unpack('n', substr($auth, 53, 2))[1];
            $credentialId = substr($auth, 55, $len);
            if (strlen($credentialId) !== $len) {
                throw new InvalidArgumentException('Datos de passkey inválidos.');
            }
        }

        return ['sign_count' => unpack('N', substr($auth, 33, 4))[1], 'credential_id' => $credentialId];
    }

    /** Convierte la clave pública SPKI (base64 estándar) en PEM; devuelve null si no es una clave válida del tipo esperado. */
    public function pem(string $spkiBase64, int $algorithm): ?string
    {
        $pem = "-----BEGIN PUBLIC KEY-----\n".chunk_split($spkiBase64, 64, "\n")."-----END PUBLIC KEY-----\n";
        $key = openssl_pkey_get_public($pem);
        if ($key === false) {
            return null;
        }
        $type = openssl_pkey_get_details($key)['type'] ?? null;

        return match ($algorithm) {
            -7 => $type === OPENSSL_KEYTYPE_EC ? $pem : null,
            -257 => $type === OPENSSL_KEYTYPE_RSA ? $pem : null,
            default => null,
        };
    }

    public function verifySignature(string $authDataB64, string $clientDataRaw, string $signatureB64, string $pem): bool
    {
        $signed = self::b64uDecode($authDataB64).hash('sha256', $clientDataRaw, true);

        return openssl_verify($signed, self::b64uDecode($signatureB64), $pem, OPENSSL_ALGO_SHA256) === 1;
    }
}
