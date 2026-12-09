<?php

namespace App\Http\Controllers;

use App\Support\SettingsPanel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Ajustes de leads. Mismas definiciones, validaciones y auditoría que Configuración (SettingsPanel). Permiso: ver routes/web.php. */
class LeadSettingsController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Leads/Settings', [
            'groups' => SettingsPanel::fields(config('laia.settings_modules.leads')),
            'title' => 'Ajustes de leads',
            'description' => 'Agenda para reuniones y tope diario de correos de captación.',
            'action' => '/leads/ajustes',
            'back' => '/leads',
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        SettingsPanel::save($request, config('laia.settings_modules.leads'), 'Ajustes de leads actualizados');

        return back()->with('success', 'Ajustes guardados.');
    }
}
