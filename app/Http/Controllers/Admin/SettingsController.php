<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\SettingsPanel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Infraestructura y marca. Los ajustes de mora y de leads se editan junto a su módulo (ver SettingsPanel). */
class SettingsController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Admin/Settings', ['groups' => SettingsPanel::fields(SettingsPanel::adminGroups())]);
    }

    public function update(Request $request): RedirectResponse
    {
        SettingsPanel::save($request, SettingsPanel::adminGroups(), 'Configuración del sistema actualizada');

        return back()->with('success', 'Configuración guardada.');
    }
}
