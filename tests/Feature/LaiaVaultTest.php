<?php

use App\Casts\VaultEncrypted;
use App\Models\Client;
use App\Models\VaultItem;
use App\Support\VaultKey;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

function laiaItem(array $over = []): VaultItem
{
    return VaultItem::create($over + ['client_id' => null, 'category' => 'banco', 'label' => 'Cuenta bancaria', 'username' => 'laia', 'secret' => 'clave-super-secreta', 'notes' => 'nota privada']);
}

it('el empleado no entra a las cuentas de Laia ni puede revelarlas', function () {
    $item = laiaItem();
    $emp = userWithRole('empleado');

    $this->actingAs($emp)->get('/cuentas-laia')->assertForbidden();
    $this->actingAs($emp)->postJson("/cuentas-laia/{$item->id}/revelar", ['action' => 'read'])->assertForbidden();
    $this->actingAs($emp)->post('/cuentas-laia', ['category' => 'banco', 'label' => 'X', 'secret' => 'y'])->assertForbidden();
    $this->actingAs($emp)->delete("/cuentas-laia/{$item->id}")->assertForbidden();
});

it('el CEO y el Desarrollador las ven y el listado nunca trae el secreto', function () {
    laiaItem();

    foreach (['dueno', 'sysadmin'] as $role) {
        $res = $this->actingAs(userWithRole($role))->get('/cuentas-laia')->assertOk();
        $json = json_encode($res->viewData('page')['props']);
        expect($json)->not->toContain('clave-super-secreta')->not->toContain('nota privada')->and($json)->toContain('Cuenta bancaria');
    }
});

it('quien solo puede ver no puede gestionar; con vault.laia_manage sí', function () {
    $item = laiaItem();
    $viewer = userWithRole('empleado');
    $viewer->givePermissionTo('vault.laia');

    $this->actingAs($viewer)->get('/cuentas-laia')->assertOk()->assertInertia(fn ($p) => $p->where('canManage', false));
    $this->actingAs($viewer)->put("/cuentas-laia/{$item->id}", ['category' => 'banco', 'label' => 'Cambiada'])->assertForbidden();

    $viewer->givePermissionTo('vault.laia_manage');
    $this->actingAs($viewer->fresh())->post('/cuentas-laia', ['category' => 'software', 'label' => 'Canva', 'username' => 'a@b.c', 'secret' => 'pass1'])->assertRedirect();
    expect(VaultItem::internal()->where('label', 'Canva')->first()->secret)->toBe('pass1');
});

it('revelar y copiar quedan auditados sin guardar el secreto', function () {
    $item = laiaItem();
    $ceo = userWithRole('dueno');

    $this->actingAs($ceo)->postJson("/cuentas-laia/{$item->id}/revelar", ['action' => 'read', 'field' => 'secret'])
        ->assertOk()->assertJson(['value' => 'clave-super-secreta']);
    $this->actingAs($ceo)->postJson("/cuentas-laia/{$item->id}/revelar", ['action' => 'copy'])->assertOk();

    $logs = Activity::where('log_name', 'vault')->whereIn('event', ['read', 'copy'])->get();
    expect($logs)->toHaveCount(2)->and($logs->first()->properties['scope'])->toBe('laia')
        ->and(json_encode($logs->map->properties))->not->toContain('clave-super-secreta');
});

it('no se puede usar la ruta de Laia para tocar la credencial de un cliente (ni al revés)', function () {
    $client = Client::factory()->create();
    $ofClient = VaultItem::create(['client_id' => $client->id, 'category' => 'hosting', 'label' => 'Hosting', 'secret' => 'zzz']);
    $laia = laiaItem();
    $dev = userWithRole('sysadmin');

    $this->actingAs($dev)->postJson("/cuentas-laia/{$ofClient->id}/revelar", ['action' => 'read'])->assertNotFound();
    $this->actingAs($dev)->put("/cuentas-laia/{$ofClient->id}", ['category' => 'hosting', 'label' => 'x'])->assertNotFound();
    $this->actingAs($dev)->delete("/cuentas-laia/{$ofClient->id}")->assertNotFound();
    $this->actingAs($dev)->postJson("/clientes/{$client->id}/boveda/{$laia->id}/revelar", ['action' => 'read'])->assertNotFound();
});

it('editar con el secreto vacío lo conserva, y se puede eliminar', function () {
    $item = laiaItem();
    $dev = userWithRole('sysadmin');

    $this->actingAs($dev)->put("/cuentas-laia/{$item->id}", ['category' => 'banco', 'label' => 'Renombrada', 'secret' => '', 'notes' => ''])->assertRedirect();
    expect($item->fresh()->label)->toBe('Renombrada')->and($item->fresh()->secret)->toBe('clave-super-secreta');

    $this->actingAs($dev)->delete("/cuentas-laia/{$item->id}")->assertRedirect();
    expect(VaultItem::find($item->id))->toBeNull();
});

it('con VAULT_KEY lo nuevo se cifra con la clave propia y sigue leyéndose lo viejo (APP_KEY)', function () {
    $old = laiaItem(['label' => 'Vieja']);   // cifrada con APP_KEY
    $rawOld = DB::table('vault_items')->where('id', $old->id)->value('secret');

    config(['laia.vault_key' => VaultKey::generate()]);
    $new = laiaItem(['label' => 'Nueva', 'secret' => 'clave-nueva']);
    $rawNew = DB::table('vault_items')->where('id', $new->id)->value('secret');

    // La nueva NO se puede abrir con APP_KEY; la vieja se sigue leyendo gracias al respaldo.
    expect(fn () => VaultKey::legacy()->decryptString($rawNew))->toThrow(\Illuminate\Contracts\Encryption\DecryptException::class)
        ->and(VaultItem::find($new->id)->secret)->toBe('clave-nueva')
        ->and(VaultItem::find($old->id)->secret)->toBe('clave-super-secreta')
        ->and(VaultEncrypted::decrypt($rawOld))->toBe('clave-super-secreta');
});

it('vault:rekey pasa todo a la clave propia sin perder ningún secreto', function () {
    $a = laiaItem(['label' => 'A', 'secret' => 'uno', 'notes' => null]);
    $client = Client::factory()->create();
    $b = VaultItem::create(['client_id' => $client->id, 'category' => 'hosting', 'label' => 'B', 'secret' => 'dos', 'notes' => 'tres']);

    $this->artisan('vault:rekey')->assertFailed();   // sin VAULT_KEY no hace nada

    config(['laia.vault_key' => VaultKey::generate()]);
    $this->artisan('vault:rekey', ['--dry-run' => true])->assertSuccessful();
    expect(fn () => VaultKey::primary()->decryptString(DB::table('vault_items')->where('id', $a->id)->value('secret')))->toThrow(\Illuminate\Contracts\Encryption\DecryptException::class);

    $this->artisan('vault:rekey')->assertSuccessful();
    foreach ([$a, $b] as $item) {
        expect(VaultKey::primary()->decryptString(DB::table('vault_items')->where('id', $item->id)->value('secret')))->toBe($item->fresh()->secret);
    }
    expect($b->fresh()->secret)->toBe('dos')->and($b->fresh()->notes)->toBe('tres')->and($a->fresh()->notes)->toBeNull();

    // Idempotente.
    $this->artisan('vault:rekey')->expectsOutputToContain('Re-cifrados: 0')->assertSuccessful();
});

it('una VAULT_KEY inválida falla con un mensaje claro', function () {
    config(['laia.vault_key' => 'corta']);
    expect(fn () => VaultKey::primary())->toThrow(\RuntimeException::class, 'VAULT_KEY no es válida');
});
