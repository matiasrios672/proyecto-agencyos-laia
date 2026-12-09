<?php

use App\Models\Lead;
use App\Models\User;
use App\Notifications\NewWebLead;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    config(['laia.web_leads_token' => 'secreto-de-prueba']);
});

function webPost($test, array $data, ?string $token = 'secreto-de-prueba')
{
    return $test->postJson('/api/web-leads', $data, $token ? ['Authorization' => "Bearer {$token}"] : []);
}

it('rechaza sin token o con token incorrecto', function () {
    webPost($this, ['name' => 'Ana', 'email' => 'ana@example.com'], null)->assertStatus(401);
    webPost($this, ['name' => 'Ana', 'email' => 'ana@example.com'], 'otro')->assertStatus(401);
    expect(Lead::count())->toBe(0);
});

it('queda desactivado si no hay token configurado', function () {
    config(['laia.web_leads_token' => '']);
    webPost($this, ['name' => 'Ana', 'email' => 'ana@example.com'])->assertStatus(503);
});

it('crea el lead con origen web y avisa a quien gestiona leads', function () {
    Notification::fake();
    $duena = User::factory()->create(['is_active' => true]);
    $duena->givePermissionTo('leads.edit');
    $otra = User::factory()->create(['is_active' => true]); // sin permiso: no recibe

    webPost($this, ['name' => 'Ana Pérez', 'email' => 'ANA@example.com', 'phone' => '+54 9 343 555 0000', 'brand' => 'Café Sur', 'location' => 'Paraná, Entre Ríos', 'service' => 'Gestión de Redes', 'pack' => 'Premium', 'details' => 'Quiero más consultas'])
        ->assertOk()->assertJson(['ok' => true]);

    $lead = Lead::first();
    expect($lead->source)->toBe('web')->and($lead->email)->toBe('ana@example.com')->and($lead->industry)->toBe('Gestión de Redes')
        ->and($lead->location)->toBe('Paraná, Entre Ríos')
        ->and($lead->notes)->toContain('Café Sur')->toContain('Premium')->toContain('Quiero más consultas');
    Notification::assertSentTo($duena, NewWebLead::class);
    Notification::assertNotSentTo($otra, NewWebLead::class);
});

it('no duplica: si ya existe, suma la consulta a sus notas', function () {
    Notification::fake();
    Lead::create(['name' => 'Ana', 'email' => 'ana@example.com', 'notes' => 'Nota previa']);

    webPost($this, ['name' => 'Ana', 'email' => 'ana@example.com', 'details' => 'Vuelvo a escribir'])->assertOk();

    expect(Lead::count())->toBe(1)->and(Lead::first()->notes)->toContain('Vuelvo a escribir')->toContain('Nota previa')->and(Lead::first()->source)->toBe('web');
});

it('valida los datos', function () {
    webPost($this, ['name' => '', 'email' => 'no-es-mail'])->assertStatus(422);
});
