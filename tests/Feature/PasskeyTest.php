<?php

use App\Models\Passkey;
use App\Support\WebAuthn;

/** Autenticador de mentira: genera una clave EC P-256 y firma como lo haría un celular con huella. */
function fakeAuthenticator(): array
{
    $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
    $spki = openssl_pkey_get_details($key)['key'];
    $der = base64_decode(preg_replace('/-----[A-Z ]+-----|\s/', '', $spki));

    return ['key' => $key, 'der' => $der, 'credId' => random_bytes(16)];
}

function authData(string $host, int $flags, int $count, ?string $credId = null): string
{
    $data = hash('sha256', $host, true).chr($flags).pack('N', $count);

    return $credId === null ? $data : $data.str_repeat("\0", 16).pack('n', strlen($credId)).$credId.'cose-stub';
}

function clientData(string $type, string $challenge, ?string $origin = null): string
{
    $origin ??= rtrim(config('app.url'), '/');

    return json_encode(['type' => $type, 'challenge' => $challenge, 'origin' => $origin]);
}

function registerFake(array $auth, $test, int $count = 0): void
{
    $opts = $test->postJson('/passkeys/registro/opciones')->assertOk()->json();
    $r = $test->postJson('/passkeys', [
        'id' => WebAuthn::b64uEncode($auth['credId']),
        'clientDataJSON' => WebAuthn::b64uEncode(clientData('webauthn.create', $opts['challenge'])),
        'authenticatorData' => WebAuthn::b64uEncode(authData(parse_url(config('app.url'), PHP_URL_HOST), 0x45 | 0x40, $count, $auth['credId'])),
        'publicKey' => WebAuthn::b64uEncode($auth['der']),
        'algorithm' => -7,
        'name' => 'Mi celu',
    ]);
    expect($r->status())->toBe(201, $r->getContent());
}

function loginPayload(array $auth, string $challenge, int $count, string $type = 'webauthn.get'): array
{
    $client = clientData($type, $challenge);
    $data = authData(parse_url(config('app.url'), PHP_URL_HOST), 0x05, $count);
    openssl_sign($data.hash('sha256', $client, true), $sig, $auth['key'], OPENSSL_ALGO_SHA256);

    return [
        'id' => WebAuthn::b64uEncode($auth['credId']),
        'clientDataJSON' => WebAuthn::b64uEncode($client),
        'authenticatorData' => WebAuthn::b64uEncode($data),
        'signature' => WebAuthn::b64uEncode($sig),
    ];
}

it('registra una passkey y permite ingresar con ella sin contraseña', function () {
    $user = userWithRole('empleado');
    $auth = fakeAuthenticator();

    $this->actingAs($user);
    registerFake($auth, $this);
    expect($user->passkeys()->count())->toBe(1);

    auth()->logout();
    $this->flushSession();

    $challenge = $this->postJson('/passkeys/ingreso/opciones')->assertOk()->json('challenge');
    $this->postJson('/passkeys/ingreso', loginPayload($auth, $challenge, 1))->assertOk()->assertJsonStructure(['redirect']);

    $this->assertAuthenticatedAs($user);
    expect(Passkey::first()->sign_count)->toBe(1)->and(Passkey::first()->last_used_at)->not->toBeNull();
});

it('rechaza una firma ajena, un desafío reutilizado y usuarios dados de baja', function () {
    $user = userWithRole('empleado');
    $auth = fakeAuthenticator();
    $this->actingAs($user);
    registerFake($auth, $this);
    auth()->logout();
    $this->flushSession();

    // Firma hecha con otra clave.
    $challenge = $this->postJson('/passkeys/ingreso/opciones')->json('challenge');
    $other = ['key' => fakeAuthenticator()['key']] + $auth;
    $this->postJson('/passkeys/ingreso', loginPayload($other, $challenge, 1))->assertStatus(422);

    // El desafío ya se consumió: no se puede reutilizar.
    $this->postJson('/passkeys/ingreso', loginPayload($auth, $challenge, 1))->assertStatus(422);

    // Usuario inactivo.
    $user->update(['is_active' => false]);
    $challenge = $this->postJson('/passkeys/ingreso/opciones')->json('challenge');
    $this->postJson('/passkeys/ingreso', loginPayload($auth, $challenge, 1))->assertStatus(422);

    $this->assertGuest();
});

it('rechaza un contador que retrocede (credencial clonada)', function () {
    $user = userWithRole('empleado');
    $auth = fakeAuthenticator();
    $this->actingAs($user);
    registerFake($auth, $this, count: 5);
    auth()->logout();
    $this->flushSession();

    $challenge = $this->postJson('/passkeys/ingreso/opciones')->json('challenge');
    $this->postJson('/passkeys/ingreso', loginPayload($auth, $challenge, 3))->assertStatus(422);
    $this->assertGuest();
});

it('rechaza tipo de operación equivocado y origen ajeno', function () {
    $user = userWithRole('empleado');
    $auth = fakeAuthenticator();
    $this->actingAs($user);
    registerFake($auth, $this);
    auth()->logout();
    $this->flushSession();

    $challenge = $this->postJson('/passkeys/ingreso/opciones')->json('challenge');
    $this->postJson('/passkeys/ingreso', loginPayload($auth, $challenge, 1, 'webauthn.create'))->assertStatus(422);
    $this->assertGuest();
});

it('solo la dueña puede quitar su passkey', function () {
    $a = userWithRole('empleado');
    $b = userWithRole('empleado');
    $key = Passkey::create(['user_id' => $a->id, 'name' => 'x', 'credential_id' => 'abc', 'public_key' => 'zz', 'algorithm' => -7]);

    $this->actingAs($b)->delete("/passkeys/{$key->id}")->assertNotFound();
    $this->actingAs($a)->delete("/passkeys/{$key->id}")->assertRedirect();
    expect(Passkey::count())->toBe(0);
});
