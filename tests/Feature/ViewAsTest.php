<?php

use App\Models\Client;
use App\Models\User;
use Spatie\Activitylog\Models\Activity;

/** Entra en «Ver como» y reenvía la cookie en los pedidos siguientes (el cliente de pruebas no las conserva). */
function startViewAs($t, User $target): void
{
    $res = $t->actingAs($t->admin)->post("/ver-como/{$target->id}")->assertRedirect('/');
    $res->assertCookie('laia_view_as');
    $t->withCredentials()->withCookie('laia_view_as', "{$t->admin->id}:{$target->id}");
}

beforeEach(function () {
    $this->admin = userWithRole('sysadmin');
    $this->dir = userWithRole('dueno', ['name' => 'Lucía Dirección']);
    $this->emp = userWithRole('empleado', ['name' => 'Camila Empleada']);
    $this->mine = Client::factory()->create(['business_name' => 'Cliente De Camila']);
    $this->other = Client::factory()->create(['business_name' => 'Cliente Ajeno']);
    $this->mine->users()->attach($this->emp->id);
});

it('el superadmin ve como un empleado: solo sus clientes, sin finanzas ni paneles de admin', function () {
    startViewAs($this, $this->emp);

    $this->get('/')->assertInertia(fn ($p) => $p->where('auth.user.name', 'Camila Empleada')->where('auth.user.is_sysadmin', false)->where('view_as.name', 'Camila Empleada')->where('view_as_options', []));
    $this->get("/clientes/{$this->mine->id}")->assertOk();
    $this->get("/clientes/{$this->other->id}")->assertForbidden();
    $this->get('/finanzas')->assertForbidden();
    $this->get('/admin/permisos')->assertForbidden();
    $this->get('/equipo')->assertForbidden();
});

it('ver como Dirección muestra lo de Dirección pero no el panel del superadmin', function () {
    startViewAs($this, $this->dir);

    $this->get('/finanzas')->assertOk();
    $this->get('/equipo')->assertOk();
    $this->get('/admin/permisos')->assertOk();      // el CEO gestiona permisos…
    $this->get('/admin/sistema')->assertForbidden(); // …pero lo técnico es del Desarrollador
});

it('es solo lectura: cualquier cambio se bloquea y no queda hecho a nombre de otro', function () {
    startViewAs($this, $this->dir);

    $this->post('/clientes', ['business_name' => 'No debería crearse'])->assertRedirect()->assertSessionHas('error');
    $this->postJson('/clientes', ['business_name' => 'No debería crearse'])->assertForbidden();
    $this->put("/clientes/{$this->mine->id}", ['business_name' => 'Cambiado'])->assertSessionHas('error');
    $this->post("/equipo/{$this->emp->id}/clave", ['mode' => 'generate'])->assertSessionHas('error');

    expect(Client::where('business_name', 'No debería crearse')->exists())->toBeFalse()
        ->and($this->mine->fresh()->business_name)->toBe('Cliente De Camila');
});

it('se sale de la vista con un botón y se vuelve a ser superadmin', function () {
    startViewAs($this, $this->emp);
    $this->post('/ver-como/salir')->assertRedirect('/')->assertCookieExpired('laia_view_as');
    $this->defaultCookies = []; // el navegador descarta la cookie vencida

    $this->get('/')->assertInertia(fn ($p) => $p->where('auth.user.id', $this->admin->id)->where('view_as', null)->has('view_as_options', 2));
    $this->get('/admin/permisos')->assertOk();
});

it('solo el superadmin puede usarlo, y solo para personas activas que no sean superadmin', function () {
    $this->actingAs($this->dir)->post("/ver-como/{$this->emp->id}")->assertForbidden();
    $this->actingAs($this->emp)->post("/ver-como/{$this->dir->id}")->assertForbidden();

    $baja = userWithRole('empleado', ['is_active' => false]);
    $this->actingAs($this->admin)->post("/ver-como/{$baja->id}")->assertStatus(422);
    $this->actingAs($this->admin)->post('/ver-como/'.userWithRole('sysadmin')->id)->assertStatus(422);

    // Una sesión con la marca puesta pero sin ser superadmin no sirve de nada.
    $this->actingAs($this->emp)->withUnencryptedCookie('laia_view_as', $this->emp->id.':'.$this->dir->id)->get('/finanzas')->assertForbidden();
});

it('si la persona se da de baja mientras se la mira, la vista se cierra sola', function () {
    startViewAs($this, $this->emp);
    $this->emp->update(['is_active' => false]);

    $this->get('/')->assertInertia(fn ($p) => $p->where('auth.user.id', $this->admin->id)->where('view_as', null));
});

it('queda registrado quién miró como quién', function () {
    startViewAs($this, $this->emp);
    expect(Activity::where('description', 'like', 'Entró en modo%')->where('causer_id', $this->admin->id)->where('subject_id', $this->emp->id)->exists())->toBeTrue();
});
