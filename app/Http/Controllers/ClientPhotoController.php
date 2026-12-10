<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Support\ClientPhoto;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/** Foto o logo del negocio: la ve quien ve el cliente; la cambia o quita quien puede editarlo. */
class ClientPhotoController extends Controller
{
    public function show(Client $client): Response
    {
        Gate::authorize('view', $client);

        abort_unless($client->photo_path !== null && Storage::disk('local')->exists($client->photo_path), 404);

        // La URL lleva la versión (?v=): al cambiar la foto cambia la URL, así que se puede cachear sin vencimiento.
        return Storage::disk('local')->response($client->photo_path, 'foto.webp', [
            'Content-Type' => 'image/webp',
            'Cache-Control' => 'private, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function store(Request $request, Client $client, ClientPhoto $photos): RedirectResponse
    {
        Gate::authorize('update', $client);

        $request->validate([
            'photo' => ['required', 'file', 'max:'.ClientPhoto::MAX_KB, 'mimes:jpg,jpeg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp'],
        ], [
            'photo.max' => 'La imagen puede pesar hasta 4 MB.',
            'photo.mimes' => 'Solo se aceptan imágenes JPG, PNG o WebP.',
            'photo.mimetypes' => 'Solo se aceptan imágenes JPG, PNG o WebP.',
        ], ['photo' => 'imagen']);

        $photos->store($client, $request->file('photo'));
        activity('clients')->performedOn($client)->causedBy($request->user())->log('Foto del cliente actualizada');

        return back()->with('success', 'Foto actualizada.');
    }

    public function destroy(Request $request, Client $client, ClientPhoto $photos): RedirectResponse
    {
        Gate::authorize('update', $client);

        $photos->remove($client);
        activity('clients')->performedOn($client)->causedBy($request->user())->log('Foto del cliente quitada');

        return back()->with('success', 'Foto quitada.');
    }
}
