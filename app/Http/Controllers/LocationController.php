<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Ubicación aproximada de quien la activa desde su Perfil (el navegador pide permiso).
 * Se guarda redondeada a ~1 km y solo mientras la persona la tenga activada; apagarla la borra.
 */
class LocationController extends Controller
{
    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'timezone' => ['required', 'string', 'max:64', 'timezone:all_with_bc'],
        ]);

        User::whereKey($request->user()->id)->toBase()->update([
            'geo_enabled' => true,
            'geo_lat' => round((float) $data['lat'], 2),
            'geo_lng' => round((float) $data['lng'], 2),
            'geo_timezone' => $data['timezone'],
            'geo_at' => now(),
        ]);
        activity('profile')->causedBy($request->user())->log('Activó compartir su ubicación aproximada');

        return response()->json(['ok' => true]);
    }

    public function destroy(Request $request): JsonResponse
    {
        User::whereKey($request->user()->id)->toBase()->update(['geo_enabled' => false, 'geo_lat' => null, 'geo_lng' => null, 'geo_timezone' => null, 'geo_at' => null]);
        activity('profile')->causedBy($request->user())->log('Dejó de compartir su ubicación');

        return response()->json(['ok' => true]);
    }
}
