<?php

use App\Models\Client;
use App\Models\KanbanBoard;
use App\Models\KanbanCard;
use App\Models\KanbanColumn;
use App\Notifications\DailyDigest;
use App\Notifications\TeamOverdueDigest;
use App\Support\DailyDigest as Digest;
use App\Support\NotificationPrefs;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Notification;

function cardFor($user, array $attrs = [], ?Client $client = null): KanbanCard
{
    $client ??= Client::factory()->create(['business_name' => 'Cliente '.fake()->unique()->word()]);
    $client->users()->syncWithoutDetaching([$user->id]);
    $board = KanbanBoard::firstOrCreate(['client_id' => $client->id], ['name' => 'Tablero']);
    $col = KanbanColumn::firstOrCreate(['board_id' => $board->id, 'key' => 'hacer'], ['name' => 'Hacer', 'position' => 0]);
    $card = KanbanCard::create($attrs + ['board_id' => $board->id, 'column_id' => $col->id, 'title' => 'Tarea', 'priority' => 'media', 'position' => 0]);
    $card->assignees()->attach($user);

    return $card;
}

beforeEach(function () {
    $this->emp = userWithRole('empleado', ['name' => 'Camila Sosa']);
});

it('le manda a cada persona sus tareas pendientes, con lo más urgente primero', function () {
    Notification::fake();
    cardFor($this->emp, ['title' => 'Entregar logo', 'due_date' => today()->subDays(2)]);
    cardFor($this->emp, ['title' => 'Grilla de hoy', 'due_date' => today()]);
    cardFor($this->emp, ['title' => 'Sin fecha']);

    $this->artisan('agenda:morning-digest', ['--force' => true])->assertSuccessful();

    Notification::assertSentTo($this->emp, DailyDigest::class, function (DailyDigest $n) {
        $data = $n->toArray($this->emp);

        return str_contains($data['title'], 'Camila') && str_contains($data['title'], '3 tareas pendientes')
            && str_contains($data['body'], '1 vencida') && str_contains($data['body'], '1 para hoy') && str_contains($data['body'], 'Entregar logo')
            && $data['url'] === '/mis-tareas';
    });
});

it('no molesta a quien no tiene tareas ni cuenta tareas completadas, de clientes inactivos o de otra persona', function () {
    Notification::fake();
    $otra = userWithRole('empleado');
    cardFor($otra, ['title' => 'De otra']);                                   // ajena
    cardFor($this->emp, ['title' => 'Hecha', 'completed_at' => now()]);          // completada
    $inactivo = Client::factory()->create(['is_active' => false]);
    cardFor($this->emp, ['title' => 'De cliente inactivo'], $inactivo);        // cliente inactivo

    $this->artisan('agenda:morning-digest', ['--force' => true])->assertSuccessful();

    Notification::assertNotSentTo($this->emp, DailyDigest::class);
    Notification::assertSentTo($otra, DailyDigest::class);
});

it('manda una sola vez por día, aunque el comando corra varias veces', function () {
    Notification::fake();
    cardFor($this->emp);
    Settings::set('digest.time', '00:00');
    $this->travelTo(now('America/Argentina/Buenos_Aires')->setTime(8, 0));   // un día hábil cualquiera, a la mañana
    while (now('America/Argentina/Buenos_Aires')->isWeekend()) {
        $this->travel(1)->day();
    }

    $this->artisan('agenda:morning-digest')->assertSuccessful();
    $this->artisan('agenda:morning-digest')->assertSuccessful();
    $this->artisan('agenda:morning-digest')->assertSuccessful();

    Notification::assertSentToTimes($this->emp, DailyDigest::class, 1);
});

it('respeta hora, fin de semana, mediodía y el interruptor', function () {
    $lunes = fn (string $hm) => CarbonImmutable::parse("2026-12-14 {$hm}", Digest::TZ);   // lunes
    $sabado = CarbonImmutable::parse('2026-12-12 07:30', Digest::TZ);

    expect(Digest::due($lunes('06:59')))->toBeFalse()
        ->and(Digest::due($lunes('07:00')))->toBeTrue()
        ->and(Digest::due($lunes('11:59')))->toBeTrue()
        ->and(Digest::due($lunes('12:00')))->toBeFalse()   // ya no llega a media tarde
        ->and(Digest::due($sabado))->toBeFalse();

    Settings::set('digest.weekdays_only', '0');
    expect(Digest::due($sabado))->toBeTrue();

    Settings::set('digest.time', '09:30');
    expect(Digest::due($lunes('09:29')))->toBeFalse()->and(Digest::due($lunes('09:30')))->toBeTrue();

    Settings::set('digest.enabled', '0');
    expect(Digest::due($lunes('10:00')))->toBeFalse();
});

it('fuera de horario el comando no envía nada', function () {
    Notification::fake();
    cardFor($this->emp);
    Settings::set('digest.enabled', '0');

    $this->artisan('agenda:morning-digest')->assertSuccessful();

    Notification::assertNothingSent();
});

it('Dirección recibe quién viene atrasado, y no se lo manda a quien no gestiona al equipo', function () {
    Notification::fake();
    $ceo = userWithRole('dueno', ['name' => 'Lucía']);
    $tomas = userWithRole('empleado', ['name' => 'Tomás Aguirre']);
    cardFor($this->emp, ['due_date' => today()->subDay()]);
    cardFor($this->emp, ['due_date' => today()->subDays(3)]);
    cardFor($tomas, ['due_date' => today()->subDay()]);

    $this->artisan('agenda:morning-digest', ['--force' => true])->assertSuccessful();

    Notification::assertSentTo($ceo, TeamOverdueDigest::class, function (TeamOverdueDigest $n) use ($ceo) {
        $body = $n->toArray($ceo)['body'];

        return $n->toArray($ceo)['title'] === '2 personas con tareas vencidas'
            && strpos($body, 'Camila Sosa (2)') < strpos($body, 'Tomás Aguirre (1)');   // el más atrasado primero
    });
    Notification::assertNotSentTo($this->emp, TeamOverdueDigest::class);
});

it('el reporte a Dirección se puede apagar', function () {
    Notification::fake();
    $ceo = userWithRole('dueno');
    cardFor($this->emp, ['due_date' => today()->subDay()]);
    Settings::set('digest.team_report', '0');

    $this->artisan('agenda:morning-digest', ['--force' => true])->assertSuccessful();

    Notification::assertNotSentTo($ceo, TeamOverdueDigest::class);
});

it('el aviso no revela si alguien está conectado: solo tareas', function () {
    cardFor($this->emp, ['due_date' => today()->subDay()]);
    $text = json_encode((new TeamOverdueDigest(Digest::overdueByPerson()))->toArray($this->emp));

    expect($text)->not->toContain('conectad')->not->toContain('last_seen')->not->toContain('activo');
});

it('--dry-run muestra a quién le llegaría sin enviar ni marcar nada', function () {
    Notification::fake();
    cardFor($this->emp);

    $this->artisan('agenda:morning-digest', ['--force' => true, '--dry-run' => true])->expectsOutputToContain('Camila Sosa')->assertSuccessful();

    Notification::assertNothingSent();
    expect($this->emp->fresh()->digest_sent_on)->toBeNull();
});

it('quien apagó la categoría «resumen» no lo recibe en la campana', function () {
    cardFor($this->emp);
    NotificationPrefs::update($this->emp, ['bell' => ['resumen' => false]]);

    $this->artisan('agenda:morning-digest', ['--force' => true])->assertSuccessful();

    expect($this->emp->fresh()->notifications()->count())->toBe(0);
});

it('la hora se valida en Configuración y el CEO puede cambiarla', function () {
    $ceo = userWithRole('dueno');

    $this->actingAs($ceo)->put('/admin/configuracion', ['values' => ['digest.time' => '25:99']])->assertSessionHasErrors('values.digest.time');
    $this->actingAs($ceo)->put('/admin/configuracion', ['values' => ['digest.time' => '08:15']])->assertSessionHasNoErrors();
    expect(Settings::get('digest.time'))->toBe('08:15');
});

it('está programado cada 10 minutos en horario argentino', function () {
    $events = collect(app(Schedule::class)->events())->filter(fn ($e) => str_contains($e->command, 'agenda:morning-digest'));

    expect($events)->toHaveCount(1)->and($events->first()->expression)->toBe('*/10 * * * *')->and($events->first()->timezone)->toBe('America/Argentina/Buenos_Aires');
});
