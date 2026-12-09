<?php

namespace App\Http\Controllers;

use App\Support\SettingsPanel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Ajustes de mora y cobranza. Mismas definiciones, validaciones y auditoría que Configuración (SettingsPanel). Permiso: ver routes/web.php. */
class CollectionSettingsController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Invoices/Settings', [
            'groups' => SettingsPanel::fields(config('laia.settings_modules.collections')),
            'title' => 'Ajustes de mora y cobranza',
            'description' => 'Cuándo avisar, cuánta gracia dar y si se suspende solo. Se aplican a Cobros y Cobranzas.',
            'action' => '/cobros/ajustes',
            'back' => '/cobros',
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        SettingsPanel::save($request, config('laia.settings_modules.collections'), 'Ajustes de mora y cobranza actualizados');

        return back()->with('success', 'Ajustes guardados.');
    }
}
