<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/**
 * El empleado recibe un correo con una URL firmada para definir su contraseña.
 */
class InvitationController extends Controller
{
    public function show(Request $request, User $user): Response
    {
        $this->ensureUsable($request, $user);

        return Inertia::render('Auth/AcceptInvitation', [
            'user' => ['name' => $user->name, 'email' => $user->email],
            'action' => $request->fullUrl(),
        ]);
    }

    public function store(Request $request, User $user): RedirectResponse
    {
        $this->ensureUsable($request, $user);

        $data = $request->validate([
            'password' => ['required', 'confirmed', Password::min(10)->letters()->numbers()],
        ]);

        $user->forceFill([
            'password' => $data['password'],
            'email_verified_at' => $user->email_verified_at ?? now(),
        ])->save();

        Auth::login($user);
        $request->session()->regenerate();

        return redirect('/')->with('success', '¡Contraseña configurada! Bienvenido a Agency OS.');
    }

    /** El enlace sirve una sola vez: con contraseña ya definida (o la cuenta de baja) deja de valer aunque la firma siga vigente. */
    private function ensureUsable(Request $request, User $user): void
    {
        abort_unless($request->hasValidSignature(), 403, 'El enlace de invitación venció o no es válido.');
        abort_unless($user->is_active && $user->password === null, 403, 'Esta invitación ya fue usada o ya no está disponible.');
    }
}
