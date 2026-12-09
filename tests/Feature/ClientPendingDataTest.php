<?php

use App\Models\CatalogService;
use App\Models\Client;
use App\Models\ClientService;

it('lista los datos que faltan de un cliente y se achican al completarlos', function () {
    $duena = userWithRole('dueno');
    $client = Client::create(['business_name' => 'Vacío SA']);
    $client->users()->sync([$duena->id]);

    $keys = fn () => collect($this->actingAs($duena)->get("/clientes/{$client->id}")->viewData('page')['props']['pending_data'])->pluck('key')->all();

    expect($keys())->toEqualCanonicalizing(['email', 'phone', 'contact', 'tax_id', 'services', 'vault']);

    $client->update(['email' => 'a@x.test', 'whatsapp' => '+5491155550000', 'contact_name' => 'Ana', 'tax_id' => '30-71458963-2']);
    ClientService::create(['client_id' => $client->id, 'name' => 'Redes', 'amount' => 100, 'currency' => 'ARS', 'frequency' => 'mensual', 'due_day' => 5, 'status' => 'activo', 'started_at' => today()]);

    expect($keys())->toEqualCanonicalizing(['service_owner', 'vault']);
});

it('el listado de clientes trae los pendientes de cada tarjeta', function () {
    $duena = userWithRole('dueno');
    Client::create(['business_name' => 'Sin nada']);

    $this->actingAs($duena)->get('/clientes')->assertOk()->assertInertia(fn ($p) => $p->has('clients.data.0.pending_data'));
});

it('un servicio contratado desde el catálogo queda vinculado y se cuenta en el catálogo', function () {
    $duena = userWithRole('dueno');
    $client = Client::create(['business_name' => 'Con servicio SA']);
    $entry = CatalogService::create(['name' => 'Community Management', 'price' => 10_000_00, 'currency' => 'ARS', 'frequency' => 'mensual', 'is_active' => true]);

    $this->actingAs($duena)->post("/clientes/{$client->id}/servicios", [
        'name' => $entry->name, 'amount' => '10000', 'currency' => 'ARS', 'frequency' => 'mensual', 'due_day' => 5,
        'billing_timing' => 'adelantada', 'split_rule' => '100_agencia', 'status' => 'activo', 'catalog_service_id' => $entry->id,
    ])->assertRedirect();

    expect(ClientService::where('client_id', $client->id)->value('catalog_service_id'))->toBe($entry->id);
    $this->actingAs($duena)->get('/catalogo')->assertInertia(fn ($p) => $p->where('services.0.clients_count', 1));
});
