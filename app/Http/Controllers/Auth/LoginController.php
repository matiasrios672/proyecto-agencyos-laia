<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class LoginController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('Auth/Login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $throttleKey = str($credentials['email'])->lower().'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            activity('security')->event('locked_out')
                ->withProperties(['email' => mb_substr($credentials['email'], 0, 160), 'ip' => $request->ip()])
                ->log('Ingreso bloqueado por demasiados intentos');
            throw ValidationException::withMessages([
                'email' => "Demasiados intentos. Probá de nuevo en {$seconds} segundos.",
            ]);
        }

        $creds = [...$credentials, 'is_active' => true];

        if (! Auth::validate($creds)) {
            RateLimiter::hit($throttleKey, 60);
            activity('security')->event('login_failed')
                ->withProperties(['email' => mb_substr($credentials['email'], 0, 160), 'ip' => $request->ip(), 'agent' => mb_substr((string) $request->userAgent(), 0, 200)])
                ->log('Intento de ingreso fallido');
            throw ValidationException::withMessages(['email' => 'Las credenciales no son correctas.']);
        }

        RateLimiter::clear($throttleKey);
        $user = Auth::getProvider()->retrieveByCredentials($creds);
        $request->session()->regenerate();

        // Con 2FA activo todavía NO se inicia sesión: queda solo el id pendiente (vence en 5 min) hasta verificar el código.
        if ($user->hasTwoFactorEnabled()) {
            $request->session()->put(TwoFactorChallengeController::SESSION_KEY, [
                'id' => $user->id,
                'remember' => $request->boolean('remember'),
                'expires_at' => now()->addMinutes(5)->timestamp,
            ]);

            return redirect()->route('two-factor.challenge');
        }

        Auth::login($user, $request->boolean('remember'));

        return redirect()->intended('/');
    }

    public function destroy(Request $request): RedirectResponse
    {
        // Al salir deja de figurar en línea al instante.
        if ($request->user()) {
            User::whereKey($request->user()->id)->toBase()->update(['last_seen_at' => null]);
        }
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }
}
