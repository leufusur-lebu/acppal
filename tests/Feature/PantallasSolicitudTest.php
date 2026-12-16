<?php

use App\Enums\EstadoSolicitud;
use App\Enums\Rol;
use App\Models\Proveedor;
use App\Models\Solicitud;
use App\Models\User;
use Livewire\Volt\Volt;

test('la Capitanía autoriza desde el detalle', function () {
    $solicitud = Solicitud::factory()->enEstado(EstadoSolicitud::Enviada)->create();
    $this->actingAs(User::factory()->conRol(Rol::Capitania)->create());

    Volt::test('solicitudes.ver', ['solicitud' => $solicitud])
        ->assertSee('Autorizar')
        ->assertSee($solicitud->persona->rut)
        ->set('folio_capitania', 'F-123')
        ->call('cambiarEstado', 'autorizada')
        ->assertHasNoErrors();

    expect($solicitud->fresh())
        ->estado->toBe(EstadoSolicitud::Autorizada)
        ->folio_capitania->toBe('F-123');
});

test('cada cuenta ve solo sus solicitudes en el listado', function () {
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

test('un proveedor no puede abrir una solicitud de otro proveedor', function () {
    $solicitud = Solicitud::factory()->enEstado(EstadoSolicitud::Autorizada)->create();

    $this->actingAs(User::factory()->proveedorDe(Proveedor::factory()->create())->create())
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
