<?php

use App\Enums\InvoiceStatus;
use App\Enums\QuoteStatus;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\KanbanCard;
use App\Models\Lead;
use App\Models\Quote;
use App\Models\TeamPayout;
use App\Models\User;
use App\Notifications\CardAssigned;
use App\Notifications\ClientAssigned;
use App\Notifications\LeadFollowUpDue;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

/**
 * Recorrido completo del negocio, paso a paso y con las pantallas reales (HTTP):
 * lead → seguimiento → presupuesto → cliente → equipo → servicio → cobro → liquidación → tarea.
 */
it('del lead al cobro: recorrido completo', function () {
    Mail::fake();
    $dir = userWithRole('dueno');
    $emp = userWithRole('empleado', ['name' => 'Camila Test']);

    // 1) Dirección importa un CSV de leads.
    $csv = UploadedFile::fake()->createWithContent('leads.csv', "\xEF\xBB\xBFnombre;rubro;email;telefono\nVivero Los Aromos;Agro;hola@losaromos.test;343 455-0000\n");
    $this->actingAs($dir)->post('/leads/importar', ['file' => $csv])->assertRedirect();
    $lead = Lead::where('email', 'hola@losaromos.test')->firstOrFail();

    // 2) Programa el seguimiento para hoy: el comando avisa y aparece en su inicio.
    $this->actingAs($dir)->post("/leads/{$lead->id}/seguimiento", ['follow_up_at' => today()->toDateString(), 'follow_up_note' => 'Llamar'])->assertRedirect();
    $this->artisan('leads:follow-ups')->assertSuccessful();
    expect($dir->notifications()->where('type', LeadFollowUpDue::class)->count())->toBe(1);
    $this->actingAs($dir)->get('/')->assertInertia(fn ($p) => $p->where('today', fn ($t) => collect($t)->firstWhere('key', 'leads')['count'] === 1));

    // 3) Le crea un presupuesto desde el lead (llega precargado), lo envía y lo convierte en cliente.
    $this->actingAs($dir)->get("/presupuestos/create?lead={$lead->id}")->assertInertia(fn ($p) => $p->where('prospectPrefill.name', 'Vivero Los Aromos'));
    $this->actingAs($dir)->post('/presupuestos', quotePayload(['prospect_name' => 'Vivero Los Aromos', 'prospect_email' => 'hola@losaromos.test']))->assertRedirect();
    $quote = Quote::firstOrFail();
    $this->actingAs($dir)->post("/presupuestos/{$quote->id}/enviar", ['channel' => 'whatsapp'])->assertRedirect();
    expect($quote->fresh()->status)->toBe(QuoteStatus::Enviado);

    $this->actingAs($dir)->post("/presupuestos/{$quote->id}/convertir", ['start_date' => today()->toDateString(), 'items' => []])->assertRedirect();
    $quote->refresh();
    expect($quote->status)->toBe(QuoteStatus::Aprobado)->and($quote->converted_client_id)->not->toBeNull();
    $client = Client::findOrFail($quote->converted_client_id);
    expect($client->is_active)->toBeTrue();

    // 4) Asigna a la empleada: ella recibe el aviso y ve el cliente; antes no lo veía.
    $this->actingAs($emp)->get("/clientes/{$client->id}")->assertForbidden();
    $this->actingAs($dir)->put("/clientes/{$client->id}/equipo", ['user_ids' => [$emp->id]])->assertRedirect();
    expect($emp->notifications()->where('type', ClientAssigned::class)->count())->toBe(1);
    $this->actingAs($emp)->get("/clientes/{$client->id}")->assertOk();

    // 5) Al convertir se emitió el primer cobro de cada servicio. Dirección le asigna uno a la empleada con reparto 50 %
    //    y, al cobrarlo, se genera su liquidación.
    $service = $client->services()->firstOrFail();
    $this->actingAs($dir)->put("/clientes/{$client->id}/servicios/{$service->id}", [
        'name' => $service->name, 'amount' => '100000', 'currency' => 'ARS', 'frequency' => $service->frequency->value, 'due_day' => 10,
        'assigned_user_id' => $emp->id, 'split_rule' => 'porcentaje', 'split_percent' => '50', 'status' => 'activo',
    ])->assertRedirect();

    $invoice = Invoice::where('client_service_id', $service->id)->where('status', InvoiceStatus::Pendiente->value)->firstOrFail();
    $this->actingAs($dir)->post("/cobros/{$invoice->id}/pagar", ['payment_method' => 'transferencia'])->assertRedirect();
    expect($invoice->fresh()->status)->toBe(InvoiceStatus::Pagada);

    // También se puede cargar un cobro suelto desde la pantalla de Cobros.
    $this->actingAs($dir)->post('/cobros', ['client_id' => $client->id, 'description' => 'Extra', 'amount' => '5000', 'currency' => 'ARS', 'due_date' => today()->addDays(5)->toDateString()])->assertRedirect();
    expect(Invoice::where('description', 'Extra')->exists())->toBeTrue();

    // 6) La empleada ve su liquidación (no la de otros) pero no las finanzas de la agencia.
    $this->actingAs($emp)->get('/liquidaciones')->assertOk();
    $this->actingAs($emp)->get('/cobros')->assertForbidden();
    $this->actingAs($emp)->get('/finanzas')->assertForbidden();

    // 7) Dirección le asigna una tarea: llega el aviso, aparece en «Mis tareas» y el inicio de ella.
    $this->actingAs($dir)->post("/clientes/{$client->id}/tablero/tarjetas", [
        'title' => 'Calendario de julio', 'priority' => 'alta', 'assigned_user_ids' => [$emp->id], 'due_date' => today()->toDateString(),
    ])->assertRedirect();
    $card = KanbanCard::firstOrFail();
    expect($emp->notifications()->where('type', CardAssigned::class)->count())->toBe(1);
    $this->actingAs($emp)->get('/mis-tareas')->assertOk();
    $this->actingAs($emp)->get('/')->assertInertia(fn ($p) => $p->where('today', fn ($t) => collect($t)->firstWhere('key', 'tasks')['count'] === 1));

    // 8) Ella la mueve a «Listo» (columna final) y deja de figurar como pendiente.
    $done = $client->ensureBoard()->columns()->where('key', 'publicado')->firstOrFail();
    $this->actingAs($emp)->postJson("/clientes/{$client->id}/tablero/tarjetas/{$card->id}/mover", ['column_id' => $done->id, 'position' => 0])->assertOk();
    $this->actingAs($emp)->get('/')->assertInertia(fn ($p) => $p->where('today', fn ($t) => collect($t)->firstWhere('key', 'tasks') === null));

    expect(TeamPayout::where('user_id', $emp->id)->count())->toBe(1);
});

it('el lead que pide la baja deja de recibir correos y sale de los seguimientos', function () {
    Mail::fake();
    $dir = userWithRole('dueno');
    $lead = Lead::create(['name' => 'Panadería', 'email' => 'pan@x.test', 'follow_up_at' => today(), 'follow_up_user_id' => $dir->id]);

    $this->post($lead->unsubscribeUrl())->assertOk();
    expect($lead->fresh()->unsubscribed_at)->not->toBeNull();

    $this->actingAs($dir)->post('/leads/enviar', [
        'lead_ids' => [$lead->id], 'subject' => 'Hola', 'title' => 'Hola', 'subtitle' => '', 'message' => 'Hola {nombre}',
        'service_ids' => [], 'meeting' => false, 'meeting_url' => '',
    ]);
    Mail::assertNothingSent();

    $this->artisan('leads:follow-ups')->assertSuccessful();
    expect($dir->notifications()->count())->toBe(0);
});

it('un empleado dado de baja no puede entrar ni usar la sesión que tenía', function () {
    $emp = userWithRole('empleado');
    $this->actingAs($emp)->get('/')->assertOk();

    $emp->update(['is_active' => false]);

    $this->actingAs($emp->fresh())->get('/clientes')->assertRedirect();
});

// ─── Cuentas con contraseña temporal (sin correo) ────────────────────────────

it('el superadmin crea una cuenta con contraseña temporal: sin correo, obligada a cambiarla', function () {
    Mail::fake();
    Notification::fake();
    $admin = userWithRole('sysadmin');

    $res = $this->actingAs($admin)->postJson('/equipo/cuenta-temporal', ['name' => 'Tomás Nuevo', 'email' => 'tomas@laia.test', 'job_title' => 'Diseño', 'role' => 'empleado'])
        ->assertOk()->assertHeader('Cache-Control');
    $plain = $res->json('password');
    expect($plain)->toHaveLength(14);

    Notification::assertNothingSent();
    Mail::assertNothingSent();

    $new = User::where('email', 'tomas@laia.test')->firstOrFail();
    expect($new->must_change_password)->toBeTrue()->and($new->accountState())->toBe('active')->and($new->hasRole('empleado'))->toBeTrue();

    // Entra con la temporal, pero solo puede ir al perfil hasta cambiarla.
    auth()->logout();
    $this->post('/login', ['email' => 'tomas@laia.test', 'password' => $plain])->assertRedirect();
    $this->get('/clientes')->assertRedirect('/perfil');
    $this->get('/perfil')->assertOk();

    $this->put('/perfil/contrasena', ['current_password' => $plain, 'password' => 'Nueva-clave-2026x', 'password_confirmation' => 'Nueva-clave-2026x'])->assertRedirect();
    expect($new->fresh()->must_change_password)->toBeFalse();
    $this->get('/clientes')->assertOk();
});

it('solo quien gestiona seguridad puede crear cuentas temporales, y los roles se respetan', function () {
    $emp = userWithRole('empleado');
    $this->actingAs($emp)->postJson('/equipo/cuenta-temporal', ['name' => 'X', 'email' => 'x@laia.test', 'role' => 'empleado'])->assertForbidden();

    // Dirección no puede crear otro dueño ni sysadmin.
    $this->actingAs(userWithRole('dueno'))->postJson('/equipo/cuenta-temporal', ['name' => 'X', 'email' => 'x@laia.test', 'role' => 'sysadmin'])->assertUnprocessable();
    $this->actingAs(userWithRole('sysadmin'))->postJson('/equipo/cuenta-temporal', ['name' => 'X', 'email' => $emp->email, 'role' => 'empleado'])->assertUnprocessable();
});

it('al cambiar la contraseña de alguien se puede exigir que la cambie al ingresar', function () {
    $admin = userWithRole('sysadmin');
    $emp = userWithRole('empleado');

    $this->actingAs($admin)->postJson("/equipo/{$emp->id}/clave", ['mode' => 'generate', 'temporary' => true])->assertOk();
    expect($emp->fresh()->must_change_password)->toBeTrue();

    $this->actingAs($admin)->postJson("/equipo/{$emp->id}/clave", ['mode' => 'generate', 'temporary' => false])->assertOk();
    expect($emp->fresh()->must_change_password)->toBeFalse();
});

it('permite corregir el correo de un empleado solo con permiso de seguridad', function () {
    $owner = userWithRole('dueno');
    $emp = userWithRole('empleado');

    $this->actingAs($owner)->put("/equipo/{$emp->id}", ['name' => $emp->name, 'email' => 'Nuevo@Laia.com', 'role' => 'empleado'])
        ->assertSessionHasNoErrors();
    expect($emp->fresh()->email)->toBe('nuevo@laia.com');

    $other = userWithRole('empleado');
    $this->actingAs($owner)->put("/equipo/{$emp->id}", ['name' => $emp->name, 'email' => $other->email, 'role' => 'empleado'])
        ->assertSessionHasErrors('email');
});
