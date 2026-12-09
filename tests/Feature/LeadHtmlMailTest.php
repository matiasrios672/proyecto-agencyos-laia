<?php

use App\Mail\LeadMail;
use App\Models\Lead;
use App\Support\EmailHtml;
use Illuminate\Support\Facades\Mail;

function htmlCampaign(array $o = []): array
{
    return array_replace(['mode' => 'html', 'subject' => 'Hola {nombre}', 'html' => '<p>Hola {nombre}, de {empresa}. <a href="{baja}">Baja</a></p>'], $o);
}

it('limpia scripts, iframes, formularios, manejadores y enlaces javascript, y conserva el resto', function () {
    $dirty = '<div onclick="x()" style="color:red"><script>alert(1)</script><iframe src="https://x.test"></iframe><form action="/a"><input></form>'
        .'<a href="javascript:alert(1)">uno</a><a href="https://ok.test" onmouseover=\'y()\'>dos</a><img src="data:text/html;base64,AAA"></div>';
    $clean = EmailHtml::clean($dirty);

    expect($clean)->not->toContain('<script')->not->toContain('iframe')->not->toContain('<form')->not->toContain('onclick')
        ->not->toContain('onmouseover')->not->toContain('javascript:')->not->toContain('data:text')
        ->toContain('style="color:red"')->toContain('https://ok.test');
});

it('personaliza escapando los datos y usa el enlace de baja del lead', function () {
    $lead = Lead::create(['name' => 'Pan & "Sol" <i>', 'email' => 'p@x.test', 'industry' => 'Gastronomía']);
    $html = EmailHtml::render('<p>{nombre} · {rubro} · <a href="{baja}">baja</a></p>', $lead, $lead->unsubscribeUrl());

    expect($html)->toContain('Pan &amp; &quot;Sol&quot;')->toContain('gastronomía')->toContain('/baja/')
        ->not->toContain('& "Sol"')
        // Ya incluye {baja}: no se agrega un segundo pie.
        ->and(substr_count($html, 'No deseo recibir'))->toBe(0);
});

it('si el HTML no trae el enlace de baja se agrega un pie obligatorio (antes de </body> si existe)', function () {
    $lead = Lead::create(['name' => 'Vivero', 'email' => 'v@x.test']);

    $plain = EmailHtml::render('<p>Hola</p>', $lead, 'https://app.test/baja/1');
    expect($plain)->toContain('https://app.test/baja/1')->toContain('No deseo recibir');

    $full = EmailHtml::render('<html><body><p>Hola</p></body></html>', $lead, 'https://app.test/baja/1');
    expect(strpos($full, 'No deseo recibir'))->toBeLessThan(strpos($full, '</body>'));
});

it('el texto plano conserva los enlaces y quita el HTML', function () {
    $t = EmailHtml::toText('<style>p{color:red}</style><h1>Título</h1><p>Hola <a href="https://x.test/a">acá</a></p>');
    expect($t)->toContain('Título')->toContain('acá (https://x.test/a)')->not->toContain('<')->not->toContain('color:red');
});

it('el envío en modo HTML manda el HTML propio con baja, texto plano y cabecera List-Unsubscribe', function () {
    Mail::fake();
    $dir = userWithRole('dueno');
    $lead = Lead::create(['name' => 'Vivero Los Aromos', 'email' => 'v@x.test']);

    $this->actingAs($dir)->post('/leads/enviar', ['lead_ids' => [$lead->id]] + htmlCampaign(['meeting' => false]))->assertRedirect()->assertSessionHas('success');

    Mail::assertQueued(LeadMail::class, function (LeadMail $m) use ($lead) {
        $m->assertSeeInHtml('Hola Vivero Los Aromos');
        $m->assertSeeInHtml($lead->unsubscribeUrl());
        $m->assertSeeInText('Hola Vivero Los Aromos');

        return str_contains($m->headers()->text['List-Unsubscribe'], '/baja/') && $m->hasSubject('Hola Vivero Los Aromos');
    });
});

it('exige el HTML en ese modo, respeta el máximo y no pide título ni mensaje', function () {
    $dir = userWithRole('dueno');
    $lead = Lead::create(['name' => 'A', 'email' => 'a@x.test']);
    $post = fn (array $d) => $this->actingAs($dir)->post('/leads/enviar', ['lead_ids' => [$lead->id]] + $d);

    $post(htmlCampaign(['html' => '']))->assertSessionHasErrors('html');
    $post(htmlCampaign(['html' => str_repeat('a', EmailHtml::MAX_LENGTH + 1)]))->assertSessionHasErrors('html');
    $post(htmlCampaign(['meeting' => false]))->assertSessionHasNoErrors();
    // El modo diseño sigue exigiendo título y mensaje.
    $post(['subject' => 'x', 'meeting' => false])->assertSessionHasErrors(['title', 'message']);
});

it('la vista previa en modo HTML devuelve el HTML ya personalizado', function () {
    $dir = userWithRole('dueno');
    $lead = Lead::create(['name' => 'Panadería Sol', 'email' => 's@x.test']);

    $this->actingAs($dir)->postJson('/leads/vista-previa', htmlCampaign(['meeting' => false, 'lead_id' => $lead->id]))
        ->assertOk()->assertJsonPath('subject', 'Hola Panadería Sol')->assertJsonPath('html', fn ($h) => str_contains($h, 'Hola Panadería Sol') && ! str_contains($h, '{nombre}'));
});

it('«Enviarme una prueba» manda el correo a quien lo arma, marcado como prueba y sin tocar ningún lead', function () {
    Mail::fake();
    $dir = userWithRole('dueno');
    $lead = Lead::create(['name' => 'Intacto', 'email' => 'i@x.test']);

    $this->actingAs($dir)->post('/leads/prueba', htmlCampaign(['meeting' => false]))->assertRedirect()->assertSessionHas('success');

    Mail::assertQueued(LeadMail::class, fn (LeadMail $m) => $m->hasTo($dir->email) && $m->hasSubject('[Prueba] Hola Estudio Rivera'));
    expect($lead->fresh()->last_contacted_at)->toBeNull()->and($lead->contacts()->count())->toBe(0);

    // También funciona con el diseño de Laia.
    $this->actingAs($dir)->post('/leads/prueba', ['subject' => 'Hola', 'title' => 'T', 'message' => 'M', 'meeting' => false])->assertSessionHas('success');
    // Sin permiso de contactar no se puede.
    $this->actingAs(userWithRole('empleado'))->post('/leads/prueba', htmlCampaign())->assertForbidden();
});
