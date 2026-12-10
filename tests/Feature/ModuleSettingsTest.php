<?php

use App\Models\User;
use App\Support\Settings;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

function userWithPerms(array $perms): User
{
    $u = userWithRole('empleado');
    foreach ($perms as $p) {
        Permission::findOrCreate($p, 'web');
    }
    $u->givePermissionTo($perms);

    return $u;
}

describe('ajustes de mora en Cobros', function () {
    it('exige finance.collections', function () {
        $this->actingAs(userWithPerms(['finance.view']))->get('/cobros/ajustes')->assertForbidden();
        $this->actingAs(userWithPerms(['finance.view']))->put('/cobros/ajustes', ['values' => ['dunning.reminder_before_days' => '5']])->assertForbidden();
        $this->actingAs(userWithPerms(['finance.view', 'finance.collections']))->get('/cobros/ajustes')
            ->assertOk()->assertInertia(fn ($p) => $p->component('Invoices/Settings')->has('groups.Mora y suspensión')->has('groups.Finanzas')->missing('groups.Seguridad'));
    });

    it('guarda y audita', function () {
        $u = userWithPerms(['finance.view', 'finance.collections']);
        $this->actingAs($u)->put('/cobros/ajustes', ['values' => ['dunning.reminder_before_days' => '7', 'dunning.reminders_auto' => '1']])->assertRedirect();

        expect(Settings::get('dunning.reminder_before_days'))->toBe('7')->and(Settings::get('dunning.reminders_auto'))->toBe('1');
        $this->assertDatabaseHas('activity_log', ['log_name' => 'settings', 'causer_id' => $u->id]);
    });

    it('valida números e ignora claves de otros módulos', function () {
        $u = userWithPerms(['finance.view', 'finance.collections']);
        $this->actingAs($u)->put('/cobros/ajustes', ['values' => ['dunning.reminder_before_days' => '-3']])->assertSessionHasErrors('values.dunning.reminder_before_days');
        $this->actingAs($u)->put('/cobros/ajustes', ['values' => ['dunning.reminder_before_days' => 'abc']])->assertSessionHasErrors('values.dunning.reminder_before_days');

        $this->actingAs($u)->put('/cobros/ajustes', ['values' => ['smtp.host' => 'malo.test', 'leads.daily_email_limit' => '1']])->assertRedirect();
        expect(Settings::get('smtp.host'))->not->toBe('malo.test')->and(Settings::get('leads.daily_email_limit'))->toBe('50');
    });
});

describe('ajustes de leads', function () {
    it('exige leads.edit', function () {
        $this->actingAs(userWithPerms(['leads.view']))->get('/leads/ajustes')->assertForbidden();
        $this->actingAs(userWithPerms(['leads.view']))->put('/leads/ajustes', ['values' => ['leads.daily_email_limit' => '10']])->assertForbidden();
        $this->actingAs(userWithPerms(['leads.view', 'leads.edit']))->get('/leads/ajustes')
            ->assertOk()->assertInertia(fn ($p) => $p->component('Leads/Settings')->has('groups.Leads (captación)'));
    });

    it('guarda y valida el enlace https', function () {
        $u = userWithPerms(['leads.view', 'leads.edit']);
        $this->actingAs($u)->put('/leads/ajustes', ['values' => ['leads.daily_email_limit' => '20', 'leads.meeting_url' => 'https://cal.example.com/laia']])->assertRedirect();
        expect(Settings::get('leads.daily_email_limit'))->toBe('20');

        $this->actingAs($u)->put('/leads/ajustes', ['values' => ['leads.meeting_url' => 'http://inseguro.test']])->assertSessionHasErrors('values.leads.meeting_url');
    });
});

it('Configuración ya no muestra los grupos movidos ni los guarda', function () {
    $admin = userWithRole('sysadmin');
    $this->actingAs($admin)->get('/admin/configuracion')->assertOk()->assertInertia(fn ($p) => $p
        ->has('groups.Correo (SMTP)')->has('groups.Marca y contacto (correos)')
        ->missing('groups.Mora y suspensión')->missing('groups.Leads (captación)')->missing('groups.Finanzas'));

    $this->actingAs($admin)->put('/admin/configuracion', ['values' => ['dunning.reminder_before_days' => '99', 'smtp.host' => 'smtp.ok.test']])->assertRedirect();
    expect(Settings::get('dunning.reminder_before_days'))->toBe('3')->and(Settings::get('smtp.host'))->toBe('smtp.ok.test');
});

describe('communications.view', function () {
    it('separa ver de crear', function () {
        $viewer = userWithPerms(['communications.view']);
        $this->actingAs($viewer)->get('/comunicados')->assertOk();
        $this->actingAs($viewer)->post('/comunicados', [])->assertForbidden();

        $financeOnly = userWithPerms(['finance.view']);
        $this->actingAs($financeOnly)->get('/comunicados')->assertForbidden();
    });

    it('la migración lo da a quien tenía finance.view o finance.announcements, por rol y directo', function () {
        $viewer = userWithPerms(['finance.view']);
        $sender = userWithPerms(['finance.announcements']);
        $none = userWithPerms(['clients.view_all']);
        Permission::where('name', 'communications.view')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $migration = require database_path('migrations/2026_12_21_100000_add_communications_view_permission.php');
        $migration->up();

        expect($viewer->fresh()->can('communications.view'))->toBeTrue()
            ->and($sender->fresh()->can('communications.view'))->toBeTrue()
            ->and($none->fresh()->can('communications.view'))->toBeFalse();
    });

    it('Dirección lo trae por defecto y aparece en el catálogo de la matriz', function () {
        expect(config('laia.role_defaults.dueno'))->toContain('communications.view')
            ->and(config('laia.role_defaults.empleado'))->not->toContain('communications.view')
            ->and(config('laia.permissions.Comunicación'))->toHaveKey('communications.view');
        $this->actingAs(userWithRole('sysadmin'))->get('/admin/permisos')->assertOk()
            ->assertInertia(fn ($p) => $p->has('catalog.Comunicación'));
    });
});
