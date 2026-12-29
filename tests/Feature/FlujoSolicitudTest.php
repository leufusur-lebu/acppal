<?php

use App\Enums\EstadoSolicitud;
use App\Enums\Rol;
use App\Exceptions\TransicionNoPermitida;
use App\Models\Persona;
use App\Models\Proveedor;
use App\Models\Solicitud;
use App\Models\User;

function usuario(Rol $rol): User
{
    return User::factory()->conRol($rol)->create();
}

test('el camino principal llega a Terminada y deja historial', function () {
    $solicitud = Solicitud::factory()->create();
    $armador = $solicitud->persona;
    $capitan = Persona::factory()->create();
    $capitan->vincular($solicitud->embarcacion, Rol::Capitan);
    $proveedor = User::factory()->proveedorDe($solicitud->proveedor)->create();

    $solicitud->cambiarEstado(EstadoSolicitud::Enviada, $armador);
    $solicitud->cambiarEstado(EstadoSolicitud::Autorizada, usuario(Rol::Capitania), datos: ['folio_capitania' => '12.600/45']);
    $solicitud->asignarVehiculo($solicitud->proveedor->vehiculos()->value('id'), $proveedor);
    $solicitud->cambiarEstado(EstadoSolicitud::EnFaena, $capitan, datos: ['aviso_canal' => 'VHF 16']);
    $solicitud->registrarFinex($capitan);
    $solicitud->cambiarEstado(EstadoSolicitud::Terminada, $proveedor);

    $solicitud->refresh();
    expect($solicitud->estado)->toBe(EstadoSolicitud::Terminada)
        ->and($solicitud->folio_capitania)->toBe('12.600/45')
        ->and($solicitud->comex_at)->not->toBeNull()
        ->and($solicitud->finex_at)->not->toBeNull()
        ->and($solicitud->terminada_at)->not->toBeNull()
        ->and($solicitud->historial()->count())->toBe(4)
        ->and($solicitud->historial()->reorder('id')->first()->autor())->toBe($armador->nombre);
});

test('solo la Capitanía autoriza', function () {
    $solicitud = Solicitud::factory()->enEstado(EstadoSolicitud::Enviada)->create();

    expect(fn () => $solicitud->cambiarEstado(EstadoSolicitud::Autorizada, usuario(Rol::Administracion)))->toThrow(TransicionNoPermitida::class)
        ->and(fn () => $solicitud->cambiarEstado(EstadoSolicitud::Autorizada, $solicitud->persona))->toThrow(TransicionNoPermitida::class);
});

test('el proveedor ve la faena autorizada como Pendiente y puede marcarla terminada', function () {
    $solicitud = Solicitud::factory()->enEstado(EstadoSolicitud::Autorizada)->create();
    $proveedor = User::factory()->proveedorDe($solicitud->proveedor)->create();

    expect($solicitud->estado->etiquetaPara($proveedor->rol))->toBe('Pendiente')
        ->and($solicitud->esVisiblePara($proveedor))->toBeTrue();

    $solicitud->cambiarEstado(EstadoSolicitud::Terminada, $proveedor);

    expect($solicitud->fresh()->estado)->toBe(EstadoSolicitud::Terminada);
});

test('un proveedor no ve ni termina faenas de otro proveedor', function () {
    $solicitud = Solicitud::factory()->enEstado(EstadoSolicitud::Autorizada)->create();
    $otro = User::factory()->proveedorDe(Proveedor::factory()->create())->create();

    expect($solicitud->esVisiblePara($otro))->toBeFalse();

    $solicitud->cambiarEstado(EstadoSolicitud::Terminada, $otro);
})->throws(TransicionNoPermitida::class);

test('el proveedor no ve solicitudes que aún no están autorizadas', function () {
    $solicitud = Solicitud::factory()->enEstado(EstadoSolicitud::Enviada)->create();
    $proveedor = User::factory()->proveedorDe($solicitud->proveedor)->create();

    expect($solicitud->esVisiblePara($proveedor))->toBeFalse();
});

test('observar y rechazar exigen motivo', function (EstadoSolicitud $destino) {
    $solicitud = Solicitud::factory()->enEstado(EstadoSolicitud::Enviada)->create();

    $solicitud->cambiarEstado($destino, usuario(Rol::Capitania));
})->with([EstadoSolicitud::Observada, EstadoSolicitud::Rechazada])->throws(TransicionNoPermitida::class, 'motivo');

test('una solicitud observada vuelve a enviarse tras corregirla', function () {
    $solicitud = Solicitud::factory()->enEstado(EstadoSolicitud::Enviada)->create();
    $solicitud->cambiarEstado(EstadoSolicitud::Observada, usuario(Rol::Capitania), 'Falta el responsable de vigilancia');

    $armador = $solicitud->persona;
    expect($solicitud->esEditablePor($armador))->toBeTrue();

    $solicitud->cambiarEstado(EstadoSolicitud::Enviada, $armador);
    expect($solicitud->fresh()->estado)->toBe(EstadoSolicitud::Enviada);
});

test('una persona sin vínculo con la matrícula no puede enviar la solicitud', function () {
    $solicitud = Solicitud::factory()->create();

    $solicitud->cambiarEstado(EstadoSolicitud::Enviada, Persona::factory()->create());
})->throws(TransicionNoPermitida::class);

test('no se envía sin declaración de seguridad', function () {
    $solicitud = Solicitud::factory()->create(['declaracion_seguridad_aceptada_at' => null]);

    $solicitud->cambiarEstado(EstadoSolicitud::Enviada, $solicitud->persona);
})->throws(TransicionNoPermitida::class, 'declaración');

test('no se envía más allá de la 3.ª posición abarloada', function () {
    $solicitud = Solicitud::factory()->create(['posicion_abarloada' => 4]);

    $solicitud->cambiarEstado(EstadoSolicitud::Enviada, $solicitud->persona);
})->throws(TransicionNoPermitida::class, '3.ª');

test('no se autoriza si la SEC del proveedor está vencida', function () {
    $solicitud = Solicitud::factory()
        ->enEstado(EstadoSolicitud::Enviada)
        ->for(Proveedor::factory()->secVencida())
        ->create();

    $solicitud->cambiarEstado(EstadoSolicitud::Autorizada, usuario(Rol::Capitania));
})->throws(TransicionNoPermitida::class, 'SEC');

test('la Administración suspende y reanuda una faena en curso', function () {
    $solicitud = Solicitud::factory()->enEstado(EstadoSolicitud::EnFaena)->create();
    $administracion = usuario(Rol::Administracion);

    $solicitud->cambiarEstado(EstadoSolicitud::Suspendida, $administracion, 'Derrame en el muelle');
    $solicitud->cambiarEstado(EstadoSolicitud::EnFaena, $administracion);

    expect($solicitud->fresh()->estado)->toBe(EstadoSolicitud::EnFaena)
        ->and($solicitud->historial()->first()->estado_nuevo)->toBe(EstadoSolicitud::EnFaena);
});

test('detecta otras faenas en el mismo horario', function () {
    $autorizada = Solicitud::factory()->enEstado(EstadoSolicitud::Autorizada)->create();
    $otra = Solicitud::factory()->enEstado(EstadoSolicitud::Enviada)->create([
        'inicio_programado' => $autorizada->inicio_programado->copy()->addHour(),
        'termino_programado' => $autorizada->termino_programado->copy()->addHour(),
    ]);
    Solicitud::factory()->enEstado(EstadoSolicitud::Autorizada)->create([
        'inicio_programado' => $otra->termino_programado,
        'termino_programado' => $otra->termino_programado->copy()->addHour(),
    ]);

    expect($otra->faenasEnMismoHorario()->pluck('id')->all())->toBe([$autorizada->id]);
});
