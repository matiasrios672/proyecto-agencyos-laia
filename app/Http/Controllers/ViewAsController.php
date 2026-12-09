<?php

namespace App\Http\Controllers;

use App\Http\Middleware\ApplyViewAs;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ViewAsController extends Controller
{
    public function start(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->user()->isSysadmin(), 403);
        abort_if($user->isSysadmin() || ! $user->is_active, 422, 'Solo se puede ver como una persona activa de Dirección o Empleados.');

        activity('security')->performedOn($user)->causedBy($request->user())->log('Entró en modo «Ver como»');

        return redirect('/')->with('success', "Estás viendo el sistema como {$user->name}. Es solo lectura.")
            ->withCookie(cookie(ApplyViewAs::COOKIE, $request->user()->id.':'.$user->id, 0, '/', null, $request->isSecure(), true, false, 'lax'));
    }

    /** Se ejecuta con la identidad prestada (la sesión real sigue siendo la del Superadmin). */
    public function stop(Request $request): RedirectResponse
    {
        return redirect('/')->with('success', 'Volviste a tu vista de Superadmin.')->withCookie(cookie()->forget(ApplyViewAs::COOKIE));
    }
}
