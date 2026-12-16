<?php

use App\Enums\EstadoSolicitud;
use App\Enums\Rol;
use App\Models\Embarcacion;
use App\Models\Proveedor;
use App\Models\Solicitud;
use App\Models\User;
use Livewire\Volt\Volt;

test('el armador crea y envía una solicitud desde el formulario', function () {
    $embarcacion = Embarcacion::factory()->create();
    $proveedor = Proveedor::factory()->create();

    $this->actingAs($embarcacion->armador);

    Volt::test('solicitudes.formulario')
        ->set('embarcacion_id', (string) $embarcacion->id)
        ->set('proveedor_id', (string) $proveedor->id)
        ->set('sitio', 'Muelle principal')
        ->set('posicion_abarloada', '2')
        ->set('cantidad_litros', '2500')
        ->set('fecha', now()->addDay()->format('Y-m-d'))
        ->set('hora_inicio', '08:00')
        ->set('hora_termino', '10:00')
        ->set('responsable_vigilancia', 'Juan Pérez')
        ->set('declaracion_seguridad', true)
        ->call('guardar', true)
        ->assertHasNoErrors()
        ->assertRedirect();

    $solicitud = Solicitud::sole();
    expect($solicitud->estado)->toBe(EstadoSolicitud::Enviada)
        ->and($solicitud->posicion_abarloada)->toBe(2)
        ->and($solicitud->solicitante_id)->toBe($embarcacion->armador_id);
});

test('el formulario exige la declaración de seguridad y rechaza embarcaciones ajenas', function () {
    $ajena = Embarcacion::factory()->create();
    $this->actingAs(User::factory()->conRol(Rol::Armador)->create());

    Volt::test('solicitudes.formulario')
        ->set('embarcacion_id', (string) $ajena->id)
        ->set('declaracion_seguridad', false)
        ->call('guardar', true)
        ->assertHasErrors(['embarcacion_id', 'declaracion_seguridad']);

    expect(Solicitud::count())->toBe(0);
});

test('la Capitanía autoriza desde el detalle', function () {
    $solicitud = Solicitud::factory()->enEstado(EstadoSolicitud::Enviada)->create();
    $this->actingAs(User::factory()->conRol(Rol::Capitania)->create());

    Volt::test('solicitudes.ver', ['solicitud' => $solicitud])
        ->assertSee('Autorizar')
        ->set('folio_capitania', 'F-123')
        ->call('cambiarEstado', 'autorizada')
        ->assertHasNoErrors();

    expect($solicitud->fresh())
        ->estado->toBe(EstadoSolicitud::Autorizada)
        ->folio_capitania->toBe('F-123');
});

test('cada rol ve solo sus solicitudes en el listado', function () {
    $propia = Solicitud::factory()->enEstado(EstadoSolicitud::Autorizada)->create(['sitio' => 'Sitio propio']);
    Solicitud::factory()->enEstado(EstadoSolicitud::Autorizada)->create(['sitio' => 'Sitio ajeno']);
    $proveedor = User::factory()->proveedorDe($propia->proveedor)->create();

    $this->actingAs($proveedor)
        ->get('/solicitudes')
        ->assertOk()
        ->assertSee('Sitio propio')
        ->assertSee('Pendiente')
        ->assertDontSee('Sitio ajeno');

    $this->actingAs(User::factory()->conRol(Rol::Capitania)->create())
        ->get('/solicitudes')
        ->assertSee('Sitio propio')
        ->assertSee('Sitio ajeno');
});

test('no se puede abrir una solicitud ajena', function () {
    $solicitud = Solicitud::factory()->create();

    $this->actingAs(User::factory()->conRol(Rol::Armador)->create())
        ->get(route('solicitudes.ver', $solicitud))
        ->assertForbidden();
});

test('la Capitanía ve el aviso de faenas en el mismo horario', function () {
    $autorizada = Solicitud::factory()->enEstado(EstadoSolicitud::Autorizada)->create();
    $nueva = Solicitud::factory()->enEstado(EstadoSolicitud::Enviada)->create([
        'inicio_programado' => $autorizada->inicio_programado,
        'termino_programado' => $autorizada->termino_programado,
    ]);

    $this->actingAs(User::factory()->conRol(Rol::Capitania)->create())
        ->get(route('solicitudes.ver', $nueva))
        ->assertOk()
        ->assertSee('en el mismo horario');
});
