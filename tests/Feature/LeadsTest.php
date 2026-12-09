<?php

use App\Enums\LeadStatus;
use App\Mail\LeadMail;
use App\Models\CatalogService;
use App\Models\Lead;
use App\Models\LeadContact;
use App\Support\MailSettings;
use App\Support\Phone;
use App\Support\Settings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    $this->duena = userWithRole('dueno');
});

function csv(string $content): UploadedFile
{
    return UploadedFile::fake()->createWithContent('leads.csv', $content);
}

function campaign(array $overrides = []): array
{
    return $overrides + [
        'subject' => '{nombre}, una idea', 'title' => 'Hola', 'subtitle' => '', 'message' => 'Para {nombre} de {rubro}.',
        'service_ids' => [], 'meeting' => false, 'meeting_url' => '',
    ];
}

it('un empleado no accede a los leads', function () {
    $empleado = userWithRole('empleado');

    $this->actingAs($empleado)->get('/leads')->assertForbidden();
    $this->actingAs($empleado)->post('/leads', ['name' => 'X', 'email' => 'x@y.com'])->assertForbidden();
    $this->actingAs($empleado)->post('/leads/enviar', campaign(['lead_ids' => [1]]))->assertForbidden();
});

it('Dirección ve la lista', function () {
    Lead::create(['name' => 'Vivero', 'email' => 'a@vivero.test']);

    $this->actingAs($this->duena)->get('/leads')->assertOk()
        ->assertInertia(fn ($page) => $page->component('Leads/Index', false)->has('leads.data', 1));
});

it('convierte teléfonos argentinos al formato de WhatsApp', function (string $in, ?string $out) {
    expect(Phone::whatsapp($in))->toBe($out);
})->with([
    ['343 455-0000', '5493434550000'],
    ['0343 15 455-0000', '5493434550000'],
    ['011 15 5555 0101', '5491155550101'],
    ['+54 9 11 5555-0101', '5491155550101'],
    ['+54 343 4550000', '5493434550000'],
    ['+598 99 123 456', '59899123456'],
    ['455-0000', null],
    ['', null],
]);

describe('importación CSV', function () {
    it('carga con punto y coma y acentos de Excel, saltea repetidos e inválidos', function () {
        Lead::create(['name' => 'Ya está', 'email' => 'ya@lead.test']);
        $content = mb_convert_encoding("Nombre;Rubro;Email;Teléfono\nPanadería;Gastronomía;HOLA@pan.test;343 455-0000\nRepetido;x;ya@lead.test;\nSin contacto;x;;\nSolo tel;;no-es-email;11 5555 0101\n", 'Windows-1252', 'UTF-8');

        $this->actingAs($this->duena)->post('/leads/importar', ['file' => csv($content)])->assertRedirect()->assertSessionHas('success');

        expect(Lead::count())->toBe(3)
            ->and(Lead::where('email', 'hola@pan.test')->first())->name->toBe('Panadería')->industry->toBe('Gastronomía')->whatsapp->toBe('5493434550000')
            ->and(Lead::where('name', 'Solo tel')->first()->email)->toBeNull();
    });

    it('no acepta un archivo sin los títulos', function () {
        $this->actingAs($this->duena)->post('/leads/importar', ['file' => csv("a,b\n1,2\n")])->assertSessionHasErrors('file');
        expect(Lead::count())->toBe(0);
    });

    it('quita del nombre los signos que armarían un enlace', function () {
        $this->actingAs($this->duena)->post('/leads/importar', ['file' => csv("nombre,email\n\"[clic](https://malo.test)\",a@b.test\n")]);

        expect(Lead::first()->name)->not->toContain('[')->not->toContain(']');
    });
});

describe('envío de correos', function () {
    it('encola uno por lead, personalizado, y los marca como contactados', function () {
        Mail::fake();
        $lead = Lead::create(['name' => 'Vivero', 'industry' => 'Jardinería', 'email' => 'a@vivero.test']);
        $sinEmail = Lead::create(['name' => 'Sin', 'phone' => '343 455 0000']);

        $this->actingAs($this->duena)->post('/leads/enviar', campaign(['lead_ids' => [$lead->id, $sinEmail->id]]))->assertSessionHas('success');

        Mail::assertQueued(LeadMail::class, 1);
        Mail::assertQueued(LeadMail::class, function (LeadMail $m) {
            $m->assertSeeInHtml('Para Vivero de jardinería.');
            $m->assertSeeInHtml('No deseo recibir más correos');

            return $m->hasTo('a@vivero.test') && $m->envelope()->subject === 'Vivero, una idea'
                && str_contains($m->headers()->text['List-Unsubscribe'], '/baja/');
        });
        expect($lead->fresh()->status)->toBe(LeadStatus::Contactado)->and($sinEmail->fresh()->status)->toBe(LeadStatus::Nuevo);
    });

    it('no repite en 24 horas y respeta el límite diario', function () {
        Mail::fake();
        Settings::set('leads.daily_email_limit', '2');
        $ids = collect(range(1, 3))->map(fn ($i) => Lead::create(['name' => "L{$i}", 'email' => "l{$i}@x.test"])->id)->all();

        $this->actingAs($this->duena)->post('/leads/enviar', campaign(['lead_ids' => $ids]));
        $this->actingAs($this->duena)->post('/leads/enviar', campaign(['lead_ids' => $ids]))->assertSessionHas('error');

        Mail::assertQueued(LeadMail::class, 2);
        expect(LeadContact::count())->toBe(2);
    });

    it('incluye los servicios elegidos y el botón de reunión', function () {
        $lead = Lead::create(['name' => 'Vivero', 'email' => 'a@vivero.test']);
        $s = CatalogService::create(['name' => 'Redes sociales', 'description' => 'Contenido mensual', 'price' => 100, 'currency' => 'ARS', 'frequency' => 'mensual', 'is_active' => true]);
        $mail = new LeadMail($lead->id, campaign(['service_ids' => [$s->id], 'meeting' => true, 'meeting_url' => 'https://agenda.test/laia']));

        $mail->assertSeeInHtml('Redes sociales');
        $mail->assertSeeInHtml('Contenido mensual');
        $mail->assertSeeInHtml('https://agenda.test/laia');
    });

    it('la vista previa devuelve el HTML y rechaza un enlace de reunión inseguro', function () {
        $this->actingAs($this->duena)->postJson('/leads/vista-previa', campaign())->assertOk()->assertJsonPath('subject', 'Estudio Rivera, una idea');
        $this->actingAs($this->duena)->postJson('/leads/vista-previa', campaign(['meeting' => true, 'meeting_url' => 'javascript:alert(1)']))
            ->assertJsonValidationErrors('meeting_url');
    });
});

describe('baja', function () {
    it('abrir el enlace no da de baja; confirmar sí, y no se le vuelve a escribir', function () {
        Mail::fake();
        $lead = Lead::create(['name' => 'Vivero', 'email' => 'a@vivero.test']);

        $this->get($lead->unsubscribeUrl())->assertOk()->assertSee('Confirmar la baja');
        expect($lead->fresh()->unsubscribed_at)->toBeNull();

        $this->post($lead->unsubscribeUrl())->assertOk()->assertSee('Su baja fue registrada');
        expect($lead->fresh()->unsubscribed_at)->not->toBeNull();

        $this->actingAs($this->duena)->post('/leads/enviar', campaign(['lead_ids' => [$lead->id]]))->assertSessionHas('error');
        Mail::assertNothingQueued();

        // Borrarlo y reimportarlo no lo vuelve a sumar.
        $lead->delete();
        $this->actingAs($this->duena)->post('/leads/importar', ['file' => csv("nombre,email\nVivero,a@vivero.test\n")]);
        expect(Lead::count())->toBe(0);
    });

    it('sin firma no funciona', function () {
        $lead = Lead::create(['name' => 'Vivero', 'email' => 'a@vivero.test']);

        $this->get("/baja/{$lead->id}")->assertForbidden();
        $this->post("/baja/{$lead->id}")->assertForbidden();
    });
});

it('registra el contacto por WhatsApp', function () {
    $lead = Lead::create(['name' => 'Vivero', 'phone' => '343 455 0000']);

    $this->actingAs($this->duena)->post("/leads/{$lead->id}/whatsapp")->assertRedirect();

    expect(LeadContact::where('channel', 'whatsapp')->count())->toBe(1)->and($lead->fresh()->status)->toBe(LeadStatus::Contactado);
});

it('el remitente del panel vale aunque el SMTP venga del entorno, y se valida', function () {
    Settings::set('smtp.from_address', 'hola@laia.test');
    MailSettings::apply();
    expect(config('mail.from.address'))->toBe('hola@laia.test');

    $admin = userWithRole('sysadmin');
    $this->actingAs($admin)->put('/admin/configuracion', ['values' => ['brand.email' => 'no-es-email']])
        ->assertSessionHasErrors('values.brand.email');
});

it('importa la ubicación (ciudad y provincia) y completa la de leads ya cargados', function () {
    $csv = "nombre,rubro,ciudad,provincia,email\nCafé Sur,gastronomía,Paraná,Entre Ríos,sur@example.com\n";
    $this->actingAs($this->duena)->post('/leads/importar', ['file' => csv($csv)])->assertSessionHasNoErrors();
    expect(Lead::where('email', 'sur@example.com')->first()->location)->toBe('Paraná, Entre Ríos');

    Lead::where('email', 'sur@example.com')->update(['location' => null]);
    $this->actingAs($this->duena)->post('/leads/importar', ['file' => csv($csv)]);
    expect(Lead::where('email', 'sur@example.com')->first()->location)->toBe('Paraná, Entre Ríos');
});
