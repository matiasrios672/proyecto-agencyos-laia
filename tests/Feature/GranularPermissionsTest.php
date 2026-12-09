<?php

use App\Models\Client;
use App\Models\KanbanCard;
use App\Models\Lead;
use App\Models\Quote;
use App\Models\User;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

function conPermisos(string ...$permissions): User
{
    $u = userWithRole('empleado');
    $u->givePermissionTo($permissions);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return $u->fresh();
}

// ─── Consistencia de la definición ───────────────────────────────────────────

it('todos los permisos de la configuración existen y no quedan los viejos', function () {
    $defined = collect(config('laia.permissions'))->flatMap(fn ($g) => array_keys($g))->all();

    expect($defined)->toBe(array_values(array_unique($defined)))
        ->and(Permission::pluck('name')->diff($defined)->all())->toBe([])
        ->and(Permission::whereIn('name', array_keys(config('laia.legacy_permissions')))->count())->toBe(0);

    foreach (config('laia.role_defaults') as $perms) {
        expect(array_diff($perms, $defined))->toBe([]);
    }
});

it('cada permiso nuevo del mapa viejo existe en la definición', function () {
    $defined = collect(config('laia.permissions'))->flatMap(fn ($g) => array_keys($g))->all();

    foreach (config('laia.legacy_permissions') as $old => $new) {
        expect(array_diff($new, $defined))->toBe([], "mapa de {$old}");
    }
});

it('la migración reparte el permiso viejo entre las acciones nuevas, en roles y en personas', function () {
    $legacy = ['clients.manage', 'quotes.manage', 'leads.manage'];
    foreach ($legacy as $name) {
        Permission::findOrCreate($name, 'web');
    }
    $rol = Role::findByName('empleado');
    $rol->revokePermissionTo(['clients.create', 'clients.edit', 'clients.assign', 'clients.delete', 'clients.restore']);
    $rol->givePermissionTo('clients.manage');

    $persona = userWithRole('dueno');
    $persona->revokePermissionTo(config('laia.legacy_permissions.leads.manage', []));
    $persona->givePermissionTo('leads.manage');
    Role::findByName('dueno')->revokePermissionTo(config('laia.legacy_permissions')['leads.manage']);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    (require database_path('migrations/2026_12_13_100000_split_permissions_into_actions.php'))->up();

    expect($rol->fresh()->hasPermissionTo('clients.create'))->toBeTrue()
        ->and($rol->fresh()->hasPermissionTo('clients.restore'))->toBeTrue()
        ->and($persona->fresh()->hasPermissionTo('leads.contact'))->toBeTrue()
        ->and(Permission::whereIn('name', $legacy)->count())->toBe(0);
});

// ─── Clientes ────────────────────────────────────────────────────────────────

it('editar un cliente no implica eliminarlo ni asignarlo', function () {
    $client = Client::factory()->create();
    $u = conPermisos('clients.view_all', 'clients.edit');

    $this->actingAs($u)->get("/clientes/{$client->id}")->assertOk()
        ->assertInertia(fn ($p) => $p->where('can.update', true)->where('can.delete', false)->where('can.assign', false));
    $this->actingAs($u)->delete("/clientes/{$client->id}")->assertForbidden();
    $this->actingAs($u)->put("/clientes/{$client->id}/equipo", ['user_ids' => []])->assertForbidden();
});

it('sin clients.restore no se ve la papelera', function () {
    $this->actingAs(conPermisos('clients.view_all', 'clients.delete'))->get('/clientes-eliminados')->assertForbidden();
    $this->actingAs(conPermisos('clients.view_all', 'clients.restore'))->get('/clientes-eliminados')->assertOk();
});

it('dar de alta es un permiso aparte', function () {
    $this->actingAs(conPermisos('clients.view'))->get('/clientes/create')->assertForbidden();
    $this->actingAs(conPermisos('clients.view', 'clients.create'))->get('/clientes/create')->assertOk();
});

// ─── Bóveda ──────────────────────────────────────────────────────────────────

it('crear, editar y borrar credenciales son permisos distintos', function () {
    $client = Client::factory()->create();
    $client->users()->attach($u = conPermisos('clients.view', 'vault.create'));
    $payload = ['category' => 'hosting', 'label' => 'Hosting', 'secret' => 'x'];

    $this->actingAs($u)->post("/clientes/{$client->id}/boveda", $payload)->assertRedirect();
    $item = $client->vaultItems()->first();

    $this->actingAs($u)->put("/clientes/{$client->id}/boveda/{$item->id}", $payload)->assertForbidden();
    $this->actingAs($u)->delete("/clientes/{$client->id}/boveda/{$item->id}")->assertForbidden();

    $u->givePermissionTo('vault.edit', 'vault.delete');
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->actingAs($u->fresh())->put("/clientes/{$client->id}/boveda/{$item->id}", $payload)->assertRedirect();
    $this->actingAs($u->fresh())->delete("/clientes/{$client->id}/boveda/{$item->id}")->assertRedirect();
});

// ─── Presupuestos y catálogo ─────────────────────────────────────────────────

it('crear un presupuesto no permite enviarlo ni resolverlo', function () {
    $dir = userWithRole('dueno');
    $this->actingAs($dir)->post('/presupuestos', quotePayload())->assertRedirect();
    $quote = Quote::first();

    $u = conPermisos('quotes.view', 'quotes.create');
    $this->actingAs($u)->get('/presupuestos/create')->assertOk();
    $this->actingAs($u)->post("/presupuestos/{$quote->id}/enviar", ['channel' => 'whatsapp'])->assertForbidden();
    $this->actingAs($u)->post("/presupuestos/{$quote->id}/rechazar")->assertForbidden();
    $this->actingAs($u)->get("/presupuestos/{$quote->id}/edit")->assertForbidden();

    $u->givePermissionTo('quotes.send');
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->actingAs($u->fresh())->post("/presupuestos/{$quote->id}/enviar", ['channel' => 'whatsapp'])->assertRedirect();
});

it('el catálogo tiene su propio permiso de ver y de gestionar', function () {
    $this->actingAs(conPermisos('quotes.view'))->get('/catalogo')->assertForbidden();
    $ver = conPermisos('catalog.view');
    $this->actingAs($ver)->get('/catalogo')->assertOk()->assertInertia(fn ($p) => $p->where('can.manage', false));
    $this->actingAs($ver)->post('/catalogo', ['name' => 'X', 'price' => '10', 'currency' => 'ARS', 'frequency' => 'unico'])->assertForbidden();
});

// ─── Finanzas ────────────────────────────────────────────────────────────────

it('cada acción financiera tiene su permiso', function () {
    $cobros = conPermisos('finance.view', 'finance.invoices');

    $this->actingAs($cobros)->post('/egresos', [])->assertForbidden();
    $this->actingAs($cobros)->post('/comunicados', [])->assertForbidden();
    $this->actingAs($cobros)->post('/liquidaciones/liquidar', [])->assertForbidden();
    $this->actingAs($cobros)->post('/cobranzas/modo', [])->assertForbidden();
    // Lo que sí tiene: pasa la autorización (la validación del formulario es otra capa).
    $this->actingAs($cobros)->post('/cobros', [])->assertSessionHasErrors();

    $egresos = conPermisos('finance.view', 'finance.expenses');
    $this->actingAs($egresos)->post('/cobros', [])->assertForbidden();
    $this->actingAs($egresos)->post('/egresos', [])->assertSessionHasErrors();
});

it('LaiaTime se maneja con su propio permiso', function () {
    $ver = conPermisos('finance.view');
    $this->actingAs($ver)->get('/admin/laiatime')->assertOk()->assertInertia(fn ($p) => $p->where('can.manage', false));
    $this->actingAs($ver)->post('/admin/laiatime/sincronizar')->assertForbidden();
});

// ─── Equipo ──────────────────────────────────────────────────────────────────

it('ver el equipo no permite invitar, editar, dar de baja ni cambiar claves', function () {
    $otro = userWithRole('empleado');
    $u = conPermisos('employees.view');

    $this->actingAs($u)->get('/equipo')->assertOk()
        ->assertInertia(fn ($p) => $p->where('can.create', false)->where('can.edit', false)->where('can.deactivate', false)->where('can.security', false));
    $this->actingAs($u)->post('/equipo', ['name' => 'N', 'email' => 'n@x.test', 'role' => 'empleado'])->assertForbidden();
    $this->actingAs($u)->put("/equipo/{$otro->id}", ['name' => 'N', 'role' => 'empleado'])->assertForbidden();
    $this->actingAs($u)->post("/equipo/{$otro->id}/estado")->assertForbidden();
    $this->actingAs($u)->post("/equipo/{$otro->id}/clave", [])->assertForbidden();
    $this->actingAs($u)->post("/equipo/{$otro->id}/2fa/restablecer")->assertForbidden();
    $this->actingAs($u)->put("/equipo/{$otro->id}/datos-bancarios", [])->assertForbidden();
});

it('los datos bancarios de otros solo viajan con employees.bank', function () {
    $dir = userWithRole('empleado');
    $sin = conPermisos('employees.view', 'employees.edit');
    $con = conPermisos('employees.view', 'employees.edit', 'employees.bank');

    $this->actingAs($sin)->get('/equipo')->assertInertia(fn ($p) => $p->where('employees', fn ($e) => collect($e)->firstWhere('id', $dir->id)['bank'] === null));
    $this->actingAs($con)->get('/equipo')->assertInertia(fn ($p) => $p->where('employees', fn ($e) => collect($e)->firstWhere('id', $dir->id)['bank'] !== null));
});

// ─── Leads ───────────────────────────────────────────────────────────────────

it('cargar, editar, contactar y borrar leads son permisos distintos', function () {
    $lead = Lead::create(['name' => 'Vivero', 'email' => 'v@x.test']);
    $ver = conPermisos('leads.view');

    $this->actingAs($ver)->get('/leads')->assertOk()
        ->assertInertia(fn ($p) => $p->where('can.create', false)->where('can.edit', false)->where('can.contact', false)->where('can.delete', false));
    $this->actingAs($ver)->post('/leads', ['name' => 'N', 'email' => 'n@x.test'])->assertForbidden();
    $this->actingAs($ver)->post("/leads/{$lead->id}/estado", ['status' => 'contactado'])->assertForbidden();
    $this->actingAs($ver)->post('/leads/enviar', ['lead_ids' => [$lead->id]])->assertForbidden();
    $this->actingAs($ver)->delete("/leads/{$lead->id}")->assertForbidden();

    $this->actingAs(conPermisos('leads.view', 'leads.create'))->post('/leads', ['name' => 'N', 'email' => 'n@x.test'])->assertRedirect();
    $this->actingAs(conPermisos('leads.view', 'leads.edit'))->post("/leads/{$lead->id}/estado", ['status' => 'contactado'])->assertRedirect();
    $this->actingAs(conPermisos('leads.view', 'leads.delete'))->delete("/leads/{$lead->id}")->assertRedirect();
});

// ─── Contenido y tareas ──────────────────────────────────────────────────────

it('las tarjetas se crean, editan y borran con permisos separados', function () {
    $client = Client::factory()->create();
    // Sin rol: solo tiene lo que se le da acá (el empleado ya trae editar y borrar tarjetas por defecto).
    $u = User::factory()->create();
    $u->givePermissionTo(['clients.view', 'content.view', 'tasks.create']);
    $client->users()->attach($u);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $u = $u->fresh();

    $this->actingAs($u)->post("/clientes/{$client->id}/tablero/tarjetas", ['title' => 'Logo', 'priority' => 'alta'])->assertRedirect();
    $card = KanbanCard::first();

    $this->actingAs($u)->put("/clientes/{$client->id}/tablero/tarjetas/{$card->id}", ['title' => 'Otro', 'priority' => 'alta'])->assertForbidden();
    $this->actingAs($u)->delete("/clientes/{$client->id}/tablero/tarjetas/{$card->id}")->assertForbidden();
});

// ─── Administración ──────────────────────────────────────────────────────────

it('las plantillas de correo y el estado del sistema se pueden delegar; los permisos y la configuración no', function () {
    $plain = userWithRole('dueno');
    $this->actingAs($plain)->get('/admin/correos')->assertForbidden();
    $this->actingAs($plain)->get('/admin/sistema')->assertForbidden();

    $mail = conPermisos('admin.mail_templates');
    $this->actingAs($mail)->get('/admin/correos')->assertOk();
    $this->actingAs($mail)->get('/admin/sistema')->assertForbidden();

    $sys = conPermisos('admin.system');
    $this->actingAs($sys)->get('/admin/sistema')->assertOk();

    foreach ([$plain, $mail, $sys] as $u) {
        $this->actingAs($u)->get('/admin/permisos')->assertForbidden();
        $this->actingAs($u)->get('/admin/configuracion')->assertForbidden();
    }
});

it('el superadministrador sigue pasando por todo', function () {
    $s = userWithRole('sysadmin');

    $this->actingAs($s)->get('/admin/permisos')->assertOk();
    $this->actingAs($s)->get('/admin/correos')->assertOk();
    $this->actingAs($s)->get('/admin/sistema')->assertOk();
});

it('la matriz acepta los permisos nuevos y rechaza los viejos', function () {
    $s = userWithRole('sysadmin');

    $this->actingAs($s)->postJson('/admin/permisos/rol', ['role' => 'empleado', 'permission' => 'quotes.send', 'enabled' => true])->assertOk();
    expect(Role::findByName('empleado')->hasPermissionTo('quotes.send'))->toBeTrue();

    $this->actingAs($s)->postJson('/admin/permisos/rol', ['role' => 'empleado', 'permission' => 'quotes.manage', 'enabled' => true])->assertUnprocessable();
});

it('se puede dar o quitar un grupo entero de permisos a un rol, y queda auditado', function () {
    $s = userWithRole('sysadmin');
    $leads = array_keys(config('laia.permissions')['Leads']);

    $this->actingAs($s)->postJson('/admin/permisos/rol/grupo', ['role' => 'empleado', 'group' => 'Leads', 'enabled' => true])->assertOk();
    foreach ($leads as $p) {
        expect(Role::findByName('empleado')->hasPermissionTo($p))->toBeTrue();
    }

    $this->actingAs($s)->postJson('/admin/permisos/rol/grupo', ['role' => 'empleado', 'group' => 'Leads', 'enabled' => false])->assertOk();
    foreach ($leads as $p) {
        expect(Role::findByName('empleado')->hasPermissionTo($p))->toBeFalse();
    }

    $this->actingAs($s)->postJson('/admin/permisos/rol/grupo', ['role' => 'empleado', 'group' => 'Inventado', 'enabled' => true])->assertUnprocessable();
    $this->actingAs(userWithRole('dueno'))->postJson('/admin/permisos/rol/grupo', ['role' => 'empleado', 'group' => 'Leads', 'enabled' => true])->assertForbidden();
    expect(Activity::where('log_name', 'permissions')->count())->toBeGreaterThanOrEqual(2);
});

// ─── Ayuda de la matriz ──────────────────────────────────────────────────────

it('las dependencias y las plantillas apuntan a permisos que existen', function () {
    $defined = collect(config('laia.permissions'))->flatMap(fn ($g) => array_keys($g))->all();

    foreach (config('laia.dependencies') as $perm => $needs) {
        expect($defined)->toContain($perm)->and(array_diff($needs, $defined))->toBe([], "dependencia de {$perm}");
    }
    foreach (config('laia.presets') as $key => $preset) {
        expect(array_diff($preset['permissions'], $defined))->toBe([], "plantilla {$key}");
        // Una plantilla no debe dejar permisos que no sirven: cada uno trae lo que necesita.
        foreach ($preset['permissions'] as $perm) {
            $needs = config('laia.dependencies')[$perm] ?? null;
            expect($needs === null || count(array_intersect($needs, $preset['permissions'])) > 0)->toBeTrue("{$key}: {$perm} sin ".($needs[0] ?? ''));
        }
    }
});

it('aplicar una plantilla suma permisos directos, no duplica los del rol y queda auditado', function () {
    $s = userWithRole('sysadmin');
    $emp = userWithRole('empleado');

    $this->actingAs($s)->postJson("/admin/permisos/usuario/{$emp->id}/plantilla", ['preset' => 'ventas'])->assertOk();
    $emp = $emp->fresh();

    expect($emp->can('leads.contact'))->toBeTrue()->and($emp->can('quotes.send'))->toBeTrue()
        // clients.view ya lo daba el rol: no queda como permiso directo.
        ->and($emp->permissions->pluck('name')->all())->not->toContain('clients.view')
        // Sumar no quita: lo que ya tenía sigue.
        ->and($emp->can('tasks.edit'))->toBeTrue();

    $this->actingAs($s)->postJson("/admin/permisos/usuario/{$emp->id}/plantilla", ['preset' => 'inventada'])->assertUnprocessable();
    $this->actingAs($s)->postJson("/admin/permisos/usuario/{$s->id}/plantilla", ['preset' => 'ventas'])->assertStatus(422);
    $this->actingAs(userWithRole('dueno'))->postJson("/admin/permisos/usuario/{$emp->id}/plantilla", ['preset' => 'ventas'])->assertForbidden();
});

it('la matriz entrega dependencias, plantillas e historial legible', function () {
    $s = userWithRole('sysadmin');
    $this->actingAs($s)->postJson('/admin/permisos/rol', ['role' => 'empleado', 'permission' => 'leads.edit', 'enabled' => true])->assertOk();

    $this->actingAs($s)->get('/admin/permisos')->assertOk()->assertInertia(fn ($p) => $p
        ->has('dependencies')->has('presets', 4)
        ->where('history.0.text', fn ($t) => str_contains($t, 'activó') && str_contains($t, 'Empleado'))
        ->where('history.0.by', $s->name));
});
