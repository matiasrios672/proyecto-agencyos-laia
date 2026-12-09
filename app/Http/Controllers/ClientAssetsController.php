<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\ClientLink;
use App\Models\ContentGrid;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Archivos del cliente (links a Drive) y kit de marca (colores, tono). No se suben archivos: todo se linkea.
 * Ver = content.view · editar = content.upload (ambos sobre un cliente visible para la persona).
 */
class ClientAssetsController extends Controller
{
    public function storeLink(Request $request, Client $client): RedirectResponse
    {
        Gate::authorize('manageForClient', [ContentGrid::class, $client]);
        $link = $client->links()->create($this->validated($request));
        $this->log($request, $client, 'Link agregado', $link);

        return back()->with('success', 'Link agregado.');
    }

    public function updateLink(Request $request, Client $client, ClientLink $link): RedirectResponse
    {
        Gate::authorize('manageForClient', [ContentGrid::class, $client]);
        abort_unless($link->client_id === $client->id, 404);
        $link->update($this->validated($request));
        $this->log($request, $client, 'Link editado', $link);

        return back()->with('success', 'Link actualizado.');
    }

    public function destroyLink(Request $request, Client $client, ClientLink $link): RedirectResponse
    {
        Gate::authorize('manageForClient', [ContentGrid::class, $client]);
        abort_unless($link->client_id === $client->id, 404);
        $link->delete();
        $this->log($request, $client, 'Link eliminado', $link);

        return back()->with('success', 'Link eliminado.');
    }

    public function updateBrand(Request $request, Client $client): RedirectResponse
    {
        Gate::authorize('manageForClient', [ContentGrid::class, $client]);

        $data = $request->validate([
            'colors' => ['present', 'array', 'max:20'],
            'colors.*.name' => ['nullable', 'string', 'max:40'],
            'colors.*.hex' => ['required', 'string', 'regex:/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/'],
            'tone' => ['nullable', 'string', 'max:3000'],
            'hashtags' => ['nullable', 'string', 'max:500'],
        ], ['colors.*.hex.regex' => 'El color tiene que ser un código HEX, por ejemplo #1A2B5F.']);

        $client->forceFill(['brand' => [
            'colors' => collect($data['colors'])->map(fn ($c) => ['name' => trim((string) ($c['name'] ?? '')), 'hex' => strtoupper($c['hex'])])->values()->all(),
            'tone' => $data['tone'] ?? null,
            'hashtags' => $data['hashtags'] ?? null,
        ]])->save();

        activity('clients')->performedOn($client)->causedBy($request->user())->log('Kit de marca actualizado');

        return back()->with('success', 'Marca guardada.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'category' => ['required', Rule::in(array_keys(ClientLink::CATEGORIES))],
            'label' => ['required', 'string', 'max:120'],
            'url' => ['nullable', 'string', 'max:500', 'url:https'],
            'note' => ['nullable', 'string', 'max:300'],
        ], ['url.url' => 'El link tiene que empezar con https://']);

        // Las tipografías pueden ir solo con el nombre (ya instaladas); el resto necesita link.
        if (empty($data['url']) && $data['category'] !== 'tipografia') {
            throw ValidationException::withMessages(['url' => 'Pegá el link de Drive.']);
        }
        if (! empty($data['url']) && ! ClientLink::hostAllowed($data['url'])) {
            throw ValidationException::withMessages(['url' => 'Solo se aceptan links de Google Drive/Docs, Fonts, Canva, Figma o Dropbox.']);
        }

        return $data;
    }

    private function log(Request $request, Client $client, string $what, ClientLink $link): void
    {
        activity('clients')->performedOn($client)->causedBy($request->user())
            ->withProperties(['category' => $link->category, 'label' => $link->label])->log($what);
    }
}
