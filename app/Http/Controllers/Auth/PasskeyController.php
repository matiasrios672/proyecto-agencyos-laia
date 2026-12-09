<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Passkey;
use App\Support\WebAuthn;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;

/** Ingreso con huella, rostro o llave (passkeys). Es verificación fuerte: no pide además el código 2FA. */
class PasskeyController extends Controller
{
    public function __construct(private readonly WebAuthn $webauthn) {}

    // ── Registro (persona con sesión) ────────────────────────────────────────

    public function registerOptions(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'challenge' => $this->webauthn->challenge($request, 'register'),
            'rp' => ['name' => config('app.name'), 'id' => $this->webauthn->rpId($request)],
            'user' => ['id' => WebAuthn::b64uEncode((string) $user->id), 'name' => $user->email, 'displayName' => $user->name],
            'pubKeyCredParams' => array_map(fn (int $alg) => ['type' => 'public-key', 'alg' => $alg], WebAuthn::ALGORITHMS),
            'authenticatorSelection' => ['residentKey' => 'required', 'requireResidentKey' => true, 'userVerification' => 'required'],
            'excludeCredentials' => $user->passkeys()->pluck('credential_id')->map(fn ($id) => ['type' => 'public-key', 'id' => $id])->all(),
            'attestation' => 'none',
            'timeout' => 60000,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'id' => ['required', 'string', 'max:512'],
            'clientDataJSON' => ['required', 'string'],
            'authenticatorData' => ['required', 'string'],
            'publicKey' => ['required', 'string'],
            'algorithm' => ['required', 'integer', 'in:'.implode(',', WebAuthn::ALGORITHMS)],
            'name' => ['nullable', 'string', 'max:80'],
        ]);

        try {
            $this->webauthn->checkClientData($request, $data['clientDataJSON'], 'webauthn.create', 'register');
            $auth = $this->webauthn->checkAuthData($request, $data['authenticatorData'], attested: true);
            if ($auth['credential_id'] === null || ! hash_equals(WebAuthn::b64uEncode($auth['credential_id']), $data['id'])) {
                throw new InvalidArgumentException('Datos de passkey inválidos.');
            }
            $spki = WebAuthn::b64uDecode($data['publicKey']);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $base64 = base64_encode($spki);
        if ($this->webauthn->pem($base64, (int) $data['algorithm']) === null) {
            return response()->json(['message' => 'La clave del dispositivo no es compatible.'], 422);
        }
        if (Passkey::where('credential_id', $data['id'])->exists()) {
            return response()->json(['message' => 'Este dispositivo ya está registrado.'], 422);
        }

        $passkey = $request->user()->passkeys()->create([
            'name' => trim((string) ($data['name'] ?? '')) ?: 'Mi dispositivo',
            'credential_id' => $data['id'],
            'public_key' => $base64,
            'algorithm' => (int) $data['algorithm'],
            'sign_count' => $auth['sign_count'],
        ]);

        activity('security')->event('passkey_added')->causedBy($request->user())
            ->withProperties(['passkey' => $passkey->name, 'ip' => $request->ip()])->log('Registró una passkey');

        return response()->json(['id' => $passkey->id, 'name' => $passkey->name], 201);
    }

    public function destroy(Request $request, Passkey $passkey): RedirectResponse
    {
        abort_unless($passkey->user_id === $request->user()->id, 404);
        $passkey->delete();

        activity('security')->event('passkey_removed')->causedBy($request->user())
            ->withProperties(['passkey' => $passkey->name, 'ip' => $request->ip()])->log('Quitó una passkey');

        return back()->with('success', 'Passkey eliminada.');
    }

    // ── Ingreso (sin sesión) ────────────────────────────────────────────────

    public function loginOptions(Request $request): JsonResponse
    {
        return response()->json([
            'challenge' => $this->webauthn->challenge($request, 'login'),
            'rpId' => $this->webauthn->rpId($request),
            'allowCredentials' => [],
            'userVerification' => 'required',
            'timeout' => 60000,
        ]);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'id' => ['required', 'string', 'max:512'],
            'clientDataJSON' => ['required', 'string'],
            'authenticatorData' => ['required', 'string'],
            'signature' => ['required', 'string'],
        ]);

        $fail = function (string $why) use ($request) {
            activity('security')->event('login_failed')->withProperties(['ip' => $request->ip(), 'method' => 'passkey', 'why' => $why])
                ->log('Intento de ingreso con passkey fallido');

            return response()->json(['message' => 'No pudimos verificar tu passkey. Probá de nuevo o ingresá con tu contraseña.'], 422);
        };

        try {
            $clientRaw = $this->webauthn->checkClientData($request, $data['clientDataJSON'], 'webauthn.get', 'login');
            $auth = $this->webauthn->checkAuthData($request, $data['authenticatorData'], attested: false);
        } catch (InvalidArgumentException $e) {
            return $fail($e->getMessage());
        }

        $passkey = Passkey::with('user')->where('credential_id', $data['id'])->first();
        $user = $passkey?->user;
        if ($passkey === null || $user === null || ! $user->is_active) {
            return $fail('desconocida o usuario inactivo');
        }

        $pem = $this->webauthn->pem(base64_encode(base64_decode($passkey->public_key, true) ?: ''), $passkey->algorithm);
        try {
            $valid = $pem !== null && $this->webauthn->verifySignature($data['authenticatorData'], $clientRaw, $data['signature'], $pem);
        } catch (InvalidArgumentException) {
            $valid = false;
        }
        if (! $valid) {
            return $fail('firma inválida');
        }

        // Contador que no avanza = posible credencial clonada (los autenticadores que no cuentan envían siempre 0).
        if (($auth['sign_count'] > 0 || $passkey->sign_count > 0) && $auth['sign_count'] <= $passkey->sign_count) {
            return $fail('contador de uso retrocedió');
        }

        $passkey->update(['sign_count' => $auth['sign_count'], 'last_used_at' => now()]);

        $request->session()->regenerate();
        Auth::login($user, true);

        return response()->json(['redirect' => redirect()->intended('/')->getTargetUrl()]);
    }
}
