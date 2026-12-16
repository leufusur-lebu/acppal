<?php

use App\Enums\EstadoSolicitud;
use App\Enums\Rol;
use App\Models\Embarcacion;
use App\Models\Persona;
use App\Models\Proveedor;
use App\Models\Solicitud;
use App\Support\Portal;
use Illuminate\Support\Facades\Http;
use Livewire\Volt\Volt;

/** Responde la pregunta del captcha guardada en la sesión. */
function respuestaCaptcha(): string
{
    return (string) session('portal.captcha');
}

function completarAnexoA($componente, Proveedor $proveedor)
{
    return $componente
        ->set('proveedor_id', (string) $proveedor->id)
        ->set('sitio', 'Muelle principal')
        ->set('posicion_abarloada', '2')
        ->set('cantidad_litros', '2500')
        ->set('fecha', now()->addDay()->format('Y-m-d'))
        ->set('hora_inicio', '08:00')
        ->set('hora_termino', '10:00')
        ->set('responsable_vigilancia', 'Juan Pérez')
        ->set('declaracion_seguridad', true);
}

test('una persona nueva ingresa con RUT, calidad, matrícula y captcha, y envía la solicitud', function () {
    $proveedor = Proveedor::factory()->create();

    $ingreso = Volt::test('portal.ingresar')
        ->set('rut', '12345678-5')
        ->call('identificar')
        ->assertSet('paso', 2)
        ->assertSet('rut', '12.345.678-5')
        ->assertSet('eleccion', 'nueva');

    $ingreso->set('nombre', 'Pedro Soto')
        ->set('calidad', 'capitan')
        ->set('matricula', ' leb-1234 ')
        ->set('nombre_embarcacion', 'Doña Rosa')
        ->set('captcha', respuestaCaptcha())
        ->call('continuar')
        ->assertHasNoErrors()
        ->assertRedirect(route('portal.formulario'));

    $persona = Persona::where('rut', '12.345.678-5')->sole();
    $embarcacion = Embarcacion::where('matricula', 'LEB-1234')->sole();
    expect($persona->calidadEn($embarcacion))->toBe(Rol::Capitan);

    completarAnexoA(Volt::test('portal.formulario'), $proveedor)
        ->call('enviar')
        ->assertHasNoErrors()
        ->assertRedirect();

    $solicitud = Solicitud::sole();
    expect($solicitud->estado)->toBe(EstadoSolicitud::Enviada)
        ->and($solicitud->persona_id)->toBe($persona->id)
        ->and($solicitud->calidad_solicitante)->toBe(Rol::Capitan)
        ->and($solicitud->embarcacion_id)->toBe($embarcacion->id);
});

test('con un RUT conocido basta elegir una de sus matrículas', function () {
    $persona = Persona::factory()->create(['rut' => '11.111.111-1']);
    $primera = Embarcacion::factory()->create(['matricula' => 'LEB-0001']);
    $segunda = Embarcacion::factory()->create(['matricula' => 'LEB-0002']);
    $persona->vincular($primera, Rol::Armador);
    $persona->vincular($segunda, Rol::Capitan);

    Volt::test('portal.ingresar')
        ->set('rut', '11111111-1')
        ->call('identificar')
        ->assertSet('eleccion', '')
        ->assertSee('LEB-0001')
        ->assertSee('LEB-0002')
        ->assertSee('Ingresar otra matrícula')
        ->set('eleccion', (string) $segunda->id)
        ->set('captcha', respuestaCaptcha())
        ->call('continuar')
        ->assertHasNoErrors()
        ->assertRedirect(route('portal.formulario'));

    expect(session('portal.embarcacion_id'))->toBe($segunda->id)
        ->and(Persona::count())->toBe(1);
});

test('un RUT conocido puede agregar otra matrícula, aunque ya esté registrada por otra persona', function () {
    $persona = Persona::factory()->create();
    $persona->vincular(Embarcacion::factory()->create(), Rol::Armador);
    $existente = Embarcacion::factory()->create(['matricula' => 'LEB-0099']);

    Volt::test('portal.ingresar')
        ->set('rut', $persona->rut)
        ->call('identificar')
        ->set('eleccion', 'nueva')
        ->set('calidad', 'capitan')
        ->set('matricula', 'leb-0099')
        ->assertSet('matriculaRegistrada', true)
        ->set('captcha', respuestaCaptcha())
        ->call('continuar')
        ->assertHasNoErrors();

    expect($persona->calidadEn($existente))->toBe(Rol::Capitan)
        ->and(Embarcacion::where('matricula', 'LEB-0099')->count())->toBe(1);
});

test('rechaza un RUT inválido y un captcha incorrecto', function () {
    Volt::test('portal.ingresar')
        ->set('rut', '12.345.678-0')
        ->call('identificar')
        ->assertHasErrors('rut')
        ->assertSet('paso', 1);

    Volt::test('portal.ingresar')
        ->set('rut', '12.345.678-5')
        ->call('identificar')
        ->set('nombre', 'Pedro Soto')
        ->set('calidad', 'armador')
        ->set('matricula', 'LEB-5555')
        ->set('nombre_embarcacion', 'Mi Barco')
        ->set('captcha', '999')
        ->call('continuar')
        ->assertHasErrors('captcha');

    expect(Persona::count())->toBe(0);
});

test('el formulario exige haberse identificado', function () {
    Volt::test('portal.formulario')->assertRedirect(route('portal.ingresar'));
});

test('la persona ve solo las solicitudes de sus matrículas', function () {
    $propia = Solicitud::factory()->enEstado(EstadoSolicitud::Enviada)->create(['sitio' => 'Sitio propio']);
    $ajena = Solicitud::factory()->enEstado(EstadoSolicitud::Enviada)->create();
    Portal::iniciar($propia->persona, $propia->embarcacion);

    $this->get(route('portal.solicitudes'))->assertOk()
        ->assertSee($propia->embarcacion->matricula)
        ->assertDontSee($ajena->embarcacion->matricula);
    $this->get(route('portal.ver', $propia))->assertOk()->assertSee('Sitio propio');
    $this->get(route('portal.ver', $ajena))->assertForbidden();
});

test('el capitán corrige una solicitud observada y la reenvía', function () {
    $solicitud = Solicitud::factory()->enEstado(EstadoSolicitud::Observada)->create(['cantidad_litros' => 100]);
    Portal::iniciar($solicitud->persona, $solicitud->embarcacion);

    Volt::test('portal.formulario', ['solicitud' => $solicitud])
        ->set('cantidad_litros', '1500')
        ->set('declaracion_seguridad', true)
        ->call('enviar')
        ->assertHasNoErrors();

    expect($solicitud->fresh())
        ->estado->toBe(EstadoSolicitud::Enviada)
        ->cantidad_litros->toBe(1500);
});

test('el formulario ofrece días con nombre y horas cada media hora', function () {
    $solicitud = Solicitud::factory()->enEstado(EstadoSolicitud::Observada)->create([
        'inicio_programado' => now()->addDays(40)->setTime(7, 15),
        'termino_programado' => now()->addDays(40)->setTime(9, 0),
    ]);
    Portal::iniciar($solicitud->persona, $solicitud->embarcacion);

    Volt::test('portal.formulario', ['solicitud' => $solicitud])
        ->assertSee('Hoy')
        ->assertSee('Mañana')
        ->assertSee('value="'.now()->addDays(13)->format('Y-m-d').'"', false)
        ->assertSee('value="'.now()->addDays(40)->format('Y-m-d').'"', false)
        ->assertSee('value="08:30"', false)
        ->assertSee('value="07:15"', false)
        ->assertSet('fecha', now()->addDays(40)->format('Y-m-d'))
        ->assertSet('hora_inicio', '07:15');
});

test('el solicitante registra COMEX y FINEX desde el portal', function () {
    $solicitud = Solicitud::factory()->enEstado(EstadoSolicitud::Autorizada)->create();
    Portal::iniciar($solicitud->persona, $solicitud->embarcacion);

    Volt::test('portal.ver', ['solicitud' => $solicitud])
        ->call('cambiarEstado', 'en_faena')
        ->assertHasNoErrors()
        ->call('registrarFinex')
        ->assertHasNoErrors();

    expect($solicitud->fresh())
        ->estado->toBe(EstadoSolicitud::EnFaena)
        ->comex_at->not->toBeNull()
        ->finex_at->not->toBeNull();
});

test('un RUT conocido puede entrar solo a ver sus solicitudes tras el captcha', function () {
    $solicitud = Solicitud::factory()->create();

    Volt::test('portal.ingresar')
        ->set('rut', $solicitud->persona->rut)
        ->call('identificar')
        ->set('captcha', respuestaCaptcha())
        ->call('verSolicitudes')
        ->assertRedirect(route('portal.solicitudes'));

    expect(session('portal.persona_id'))->toBe($solicitud->persona_id)
        ->and(session('portal.embarcacion_id'))->toBeNull();
});

test('con claves de Turnstile el captcha se verifica con Cloudflare', function () {
    config(['services.turnstile.site_key' => 'sitio', 'services.turnstile.secret_key' => 'secreto']);
    Http::fake([
        'challenges.cloudflare.com/*' => Http::sequence()
            ->push(['success' => false])
            ->push(['success' => true]),
    ]);
    $solicitud = Solicitud::factory()->create();

    Volt::test('portal.ingresar')
        ->set('rut', $solicitud->persona->rut)
        ->call('identificar')
        ->assertSet('pregunta', null)
        ->set('captcha', 'token-malo')
        ->call('verSolicitudes')
        ->assertHasErrors('captcha')
        ->assertDispatched('captcha-reiniciar')
        ->set('captcha', 'token-bueno')
        ->call('verSolicitudes')
        ->assertRedirect(route('portal.solicitudes'));

    Http::assertSent(fn ($request) => $request['secret'] === 'secreto' && $request['response'] === 'token-bueno');
});
