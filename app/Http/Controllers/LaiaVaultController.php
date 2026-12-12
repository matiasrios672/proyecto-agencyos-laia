<?php

namespace App\Http\Controllers;

use App\Enums\VaultCategory;
use App\Http\Requests\VaultItemRequest;
use App\Models\VaultItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Cuentas de Laia (redes, hosting, banco, software…): credenciales internas, sin cliente.
 * Ver y copiar: vault.laia · agregar, editar y eliminar: vault.laia_manage (permisos en las rutas).
 * Cada lectura o copia queda auditada y, si el registro falla, no se entrega el secreto.
 */
class LaiaVaultController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('Vault/Laia', [
            'items' => VaultItem::internal()->orderBy('category')->orderBy('label')->get()->map(fn (VaultItem $i) => [
                'id' => $i->id,
                'category' => $i->category->value,
                'category_label' => $i->category->label(),
                'label' => $i->label,
                'url' => $i->url,
                'username' => $i->username,
                'has_secret' => $i->getRawOriginal('secret') !== null,
                'has_notes' => $i->getRawOriginal('notes') !== null,
            ]),
            'categories' => VaultCategory::options(),
            'canManage' => $request->user()->can('vault.laia_manage'),
        ]);
    }

    public function store(VaultItemRequest $request): RedirectResponse
    {
        $item = VaultItem::create($request->validated() + ['created_by' => $request->user()->id, 'client_id' => null]);
        $this->audit($request, $item, 'create', 'Cuenta de Laia creada en la bóveda');

        return back()->with('success', 'Cuenta guardada.');
    }

    public function update(VaultItemRequest $request, VaultItem $item): RedirectResponse
    {
        abort_unless($item->client_id === null, 404);

        $data = $request->validated();
        foreach (['secret', 'notes'] as $field) {
            if (($data[$field] ?? '') === '') {
                unset($data[$field]);
            }
        }
        $item->update($data);
        $this->audit($request, $item, 'update', 'Cuenta de Laia editada en la bóveda');

        return back()->with('success', 'Cuenta actualizada.');
    }

    public function destroy(Request $request, VaultItem $item): RedirectResponse
    {
        abort_unless($item->client_id === null, 404);

        $item->delete();
        $this->audit($request, $item, 'delete', 'Cuenta de Laia eliminada de la bóveda');

        return back()->with('success', 'Cuenta eliminada.');
    }

    public function reveal(Request $request, VaultItem $item): JsonResponse
    {
        abort_unless($item->client_id === null, 404);

        $data = $request->validate(['action' => ['required', 'in:read,copy'], 'field' => ['sometimes', 'in:secret,notes']]);
        $field = $data['field'] ?? 'secret';

        $this->audit($request, $item, $data['action'], $data['action'] === 'copy' ? 'Cuenta de Laia copiada al portapapeles' : 'Cuenta de Laia revelada', ['field' => $field]);

        return response()->json(['value' => $item->{$field}])->header('Cache-Control', 'no-store, private');
    }

    private function audit(Request $request, VaultItem $item, string $action, string $description, array $extra = []): void
    {
        // Nunca se registran valores secretos, solo quién hizo qué sobre qué ítem.
        activity('vault')->performedOn($item)->causedBy($request->user())->event($action)
            ->withProperties(['scope' => 'laia', 'label' => $item->label, 'ip' => $request->ip()] + $extra)
            ->log($description);
    }
}
