<?php

use App\Models\Client;
use App\Models\Lead;
use App\Models\User;
use Spatie\Activitylog\Models\Activity;

/** Abre el .xlsx descargado y devuelve el XML de la primera hoja y el de textos compartidos (si hay). */
function xlsxXml(string $binary): string
{
    $tmp = tempnam(sys_get_temp_dir(), 'xl');
    file_put_contents($tmp, $binary);
    $zip = new ZipArchive;
    expect($zip->open($tmp))->toBeTrue();
    $xml = $zip->getFromName('xl/worksheets/sheet1.xml').($zip->getFromName('xl/sharedStrings.xml') ?: '');
    $zip->close();
    unlink($tmp);

    return $xml;
}

function exporter(array $permissions = []): User
{
    $u = userWithRole('empleado');
    $u->givePermissionTo($permissions);

    return $u;
}

it('sin el permiso de exportar no se puede ni ver las columnas ni descargar', function () {
    $emp = userWithRole('empleado');

    $this->actingAs($emp)->getJson('/exportar/clientes/columnas')->assertForbidden();
    $this->actingAs($emp)->get('/exportar/clientes?formato=xlsx&columnas[]=business_name')->assertForbidden();
    $this->actingAs(userWithRole('empleado'))->getJson('/exportar/inexistente/columnas')->assertNotFound();
});

it('el CEO exporta clientes a Excel con las columnas elegidas, en el orden del catálogo', function () {
    Client::factory()->create(['business_name' => 'Vivero Los Aromos', 'email' => 'hola@aromos.test']);
    $ceo = userWithRole('dueno');

    $res = $this->actingAs($ceo)->get('/exportar/clientes?formato=xlsx&columnas[]=email&columnas[]=business_name')->assertOk();
    expect($res->headers->get('content-type'))->toContain('spreadsheetml')
        ->and($res->headers->get('content-disposition'))->toContain('laia-clientes-');

    $xml = xlsxXml($res->streamedContent());
    expect($xml)->toContain('Razón social')->toContain('Email')->toContain('Vivero Los Aromos')->toContain('hola@aromos.test')
        ->not->toContain('Teléfono');
    // Razón social antes que Email (orden del catálogo, no del pedido).
    expect(strpos($xml, 'Razón social'))->toBeLessThan(strpos($xml, 'Email'));
});

it('exporta a PDF', function () {
    Client::factory()->create(['business_name' => 'Cliente PDF']);

    $res = $this->actingAs(userWithRole('dueno'))->get('/exportar/clientes?formato=pdf&columnas[]=business_name')->assertOk();
    expect($res->headers->get('content-type'))->toContain('application/pdf')
        ->and(substr($res->getContent() ?: $res->streamedContent(), 0, 4))->toBe('%PDF');
});

it('un dato que empieza con = no se guarda como fórmula en el Excel', function () {
    Client::factory()->create(['business_name' => '=HYPERLINK("http://malo.example","clic")']);

    $res = $this->actingAs(userWithRole('dueno'))->get('/exportar/clientes?formato=xlsx&columnas[]=business_name')->assertOk();
    $xml = xlsxXml($res->streamedContent());

    expect($xml)->not->toContain('<f>')->not->toContain('<f ')->and($xml)->toContain('HYPERLINK');
});

it('cada persona exporta solo los clientes que puede ver', function () {
    $mine = Client::factory()->create(['business_name' => 'Cliente Mío']);
    Client::factory()->create(['business_name' => 'Cliente Ajeno']);
    $emp = exporter(['clients.export']);
    $mine->users()->attach($emp->id);

    $xml = xlsxXml($this->actingAs($emp)->get('/exportar/clientes?formato=xlsx&columnas[]=business_name')->assertOk()->streamedContent());
    expect($xml)->toContain('Cliente Mío')->not->toContain('Cliente Ajeno');
});

it('los importes solo se pueden pedir con permiso de finanzas', function () {
    $emp = exporter(['clients.export', 'clients.view_all']);

    $cols = collect($this->actingAs($emp)->getJson('/exportar/clientes/columnas')->assertOk()->json('columns'))->pluck('key');
    expect($cols)->toContain('business_name')->not->toContain('monthly_ars');

    $this->actingAs($emp)->get('/exportar/clientes?formato=xlsx&columnas[]=monthly_ars')->assertSessionHasErrors('columnas.0');

    $emp->givePermissionTo('finance.view');
    expect(collect($this->actingAs($emp->fresh())->getJson('/exportar/clientes/columnas')->json('columns'))->pluck('key'))->toContain('monthly_ars');
});

it('no existen columnas de secretos: bóveda, contraseñas ni datos bancarios', function () {
    $ceo = userWithRole('dueno');

    // Una sola petición por conjunto (hay límite de pedidos por minuto): todas las columnas peligrosas juntas.
    $bad = 'columnas[]='.implode('&columnas[]=', ['secret', 'notes_vault', 'password', 'two_factor_secret', 'bank_cbu', 'cbu', 'last_seen_at']);
    foreach (['clientes', 'equipo', 'leads'] as $dataset) {
        $res = $this->actingAs($ceo)->get("/exportar/{$dataset}?formato=xlsx&{$bad}");
        $res->assertSessionHasErrors();
        expect(array_keys(session('errors')->getBag('default')->getMessages()))->toHaveCount(7);
    }
    $teamCols = collect($this->actingAs($ceo)->getJson('/exportar/equipo/columnas')->json('columns'))->pluck('key')->implode(',');
    expect($teamCols)->not->toContain('bank')->not->toContain('password')->not->toContain('seen');
});

it('el filtro de la pantalla se respeta (estado de cuenta)', function () {
    Client::factory()->create(['business_name' => 'Al Día SA', 'account_status' => 'al_dia']);
    Client::factory()->create(['business_name' => 'Debe SA', 'account_status' => 'deuda']);

    $xml = xlsxXml($this->actingAs(userWithRole('dueno'))->get('/exportar/clientes?formato=xlsx&columnas[]=business_name&status=deuda')->streamedContent());
    expect($xml)->toContain('Debe SA')->not->toContain('Al Día SA');
});

it('valida formato y columnas', function () {
    $ceo = userWithRole('dueno');

    $this->actingAs($ceo)->get('/exportar/clientes?formato=csv&columnas[]=business_name')->assertSessionHasErrors('formato');
    $this->actingAs($ceo)->get('/exportar/clientes?formato=xlsx')->assertSessionHasErrors('columnas');
    $this->actingAs($ceo)->get('/exportar/clientes?formato=xlsx&columnas[]=business_name&status=inventado')->assertSessionHasErrors('status');
});

it('cada exportación queda en la auditoría con las columnas y la cantidad', function () {
    Client::factory()->count(3)->create();
    $ceo = userWithRole('dueno');

    $this->actingAs($ceo)->get('/exportar/clientes?formato=xlsx&columnas[]=business_name&columnas[]=email')->assertOk()->streamedContent();

    $log = Activity::where('log_name', 'exports')->latest('id')->first();
    expect($log->causer_id)->toBe($ceo->id)->and($log->properties['dataset'])->toBe('clientes')
        ->and($log->properties['rows'])->toBe(3)->and($log->properties['columns'])->toBe(['business_name', 'email']);
});

it('leads, cobros, egresos y equipo respetan su permiso', function () {
    Lead::create(['name' => 'Lead Uno', 'email' => 'lead@x.test']);

    $emp = userWithRole('empleado');
    foreach (['leads', 'cobros', 'egresos', 'equipo'] as $d) {
        $this->actingAs($emp)->getJson("/exportar/{$d}/columnas")->assertForbidden();
    }

    $ceo = userWithRole('dueno');
    foreach (['leads', 'cobros', 'egresos', 'equipo'] as $d) {
        $this->actingAs($ceo)->getJson("/exportar/{$d}/columnas")->assertOk();
    }
    $xml = xlsxXml($this->actingAs($ceo)->get('/exportar/leads?formato=xlsx&columnas[]=name&columnas[]=email')->streamedContent());
    expect($xml)->toContain('Lead Uno');

    // Finanzas: además de exportar hace falta poder ver finanzas.
    $soloExportar = exporter(['finance.export']);
    $this->actingAs($soloExportar)->getJson('/exportar/cobros/columnas')->assertForbidden();
});
