<?php

use App\Enums\EstadoSolicitud;
use App\Enums\EstadoVehiculo;
use App\Enums\Rol;
use App\Enums\TipoDocumento;
use App\Exceptions\TransicionNoPermitida;
use App\Models\InscripcionSec;
use App\Models\Proveedor;
use App\Models\Solicitud;
use App\Models\User;
use App\Models\Vehiculo;
use App\Models\VehiculoDocumento;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;

function registroProveedor(array $cambios = [])
{
    $componente = Volt::test('proveedor.registro');

    return $componente->set([
        'rut' => '761234560',
        'razon_social' => 'Petróleos Lebu SpA',
        'representante_rut' => '12345678-5',
        'representante_nombres' => 'Ana María',
        'representante_apellidos' => 'Rojas Soto',
        'email' => 'Ana@ejemplo.cl',
        'telefono' => '+56911112222',
        'password' => 'clave-segura-1',
        'password_confirmation' => 'clave-segura-1',
        'captcha' => (string) session('portal.captcha'),
        ...$cambios,
    ])->call('registrar');
}

function documentosVehiculo(): array
{
    return [
        'sec' => ['archivo' => UploadedFile::fake()->create('sec.pdf', 100, 'application/pdf'), 'numero' => 'SEC-777', 'vence' => now()->addMonths(6)->format('Y-m-d')],
        'revision_tecnica' => ['archivo' => UploadedFile::fake()->image('revision.jpg'), 'vence' => now()->addMonths(5)->format('Y-m-d')],
        'extintores' => ['archivo' => UploadedFile::fake()->create('ext.pdf', 100, 'application/pdf'), 'vence' => now()->addMonths(4)->format('Y-m-d')],
    ];
}

test('un proveedor se registra, entra y luego ingresa con RUT y contraseña', function () {
    registroProveedor()->assertHasNoErrors()->assertRedirect(route('vehiculos.index'));

    $proveedor = Proveedor::sole();
    $usuario = User::sole();
    $this->assertAuthenticatedAs($usuario);
    expect($proveedor)->rut->toBe('76.123.456-0')->representante_rut->toBe('12.345.678-5')->autorregistrado->toBeTrue()
        ->and($usuario)->rol->toBe(Rol::Proveedor)->proveedor_id->toBe($proveedor->id)->email->toBe('ana@ejemplo.cl')->name->toBe('Ana María Rojas Soto');

    auth()->logout();
    Volt::test('proveedor.ingresar')
        ->set('rut', '76123456-0')->set('password', 'otra')->call('ingresar')->assertHasErrors('rut')
        ->set('password', 'clave-segura-1')->call('ingresar')->assertHasNoErrors()->assertRedirect(route('vehiculos.index'));
    $this->assertAuthenticatedAs($usuario);
});

test('el registro valida los datos y no permite tomar una empresa ya registrada', function () {
    registroProveedor(['representante_rut' => '12.345.678-0', 'password_confirmation' => 'distinta', 'telefono' => ''])
        ->assertHasErrors(['representante_rut', 'password', 'telefono']);
    registroProveedor(['captcha' => '999'])->assertHasErrors('captcha');
    expect(Proveedor::count())->toBe(0);

    Proveedor::factory()->create(['rut' => '76.123.456-0']);
    registroProveedor()->assertHasErrors('rut');
    expect(User::count())->toBe(0);
});

test('el ingreso se bloquea tras varios intentos fallidos', function () {
    $proveedor = Proveedor::factory()->create(['rut' => '76.123.456-0']);
    User::factory()->proveedorDe($proveedor)->create();

    foreach (range(1, 5) as $i) {
        Volt::test('proveedor.ingresar')->set('rut', '76.123.456-0')->set('password', 'mala')->call('ingresar');
    }

    Volt::test('proveedor.ingresar')->set('rut', '76.123.456-0')->set('password', 'password')->call('ingresar')->assertHasErrors('rut');
    $this->assertGuest();
});

test('una cuenta de Capitanía no entra por el ingreso de proveedores', function () {
    $proveedor = Proveedor::factory()->create(['rut' => '76.123.456-0']);
    User::factory()->conRol(Rol::Capitania)->create(['proveedor_id' => $proveedor->id]);

    Volt::test('proveedor.ingresar')->set('rut', '76.123.456-0')->set('password', 'password')->call('ingresar')->assertHasErrors('rut');
    $this->assertGuest();
});

test('el proveedor ingresa un vehículo con sus documentos y queda pendiente', function () {
    $usuario = User::factory()->proveedorDe(Proveedor::factory()->create())->create();
    $this->actingAs($usuario);

    $this->post(route('vehiculos.store'), ['patente' => 'bbcl-23', 'documentos' => documentosVehiculo()])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('vehiculos.index'));

    $vehiculo = Vehiculo::sole();
    expect($vehiculo)->patente->toBe('BBCL23')->estado->toBe(EstadoVehiculo::Pendiente)
        ->and($vehiculo->documentos)->toHaveCount(3)
        ->and($vehiculo->documento(TipoDocumento::Sec)->numero)->toBe('SEC-777');
    $vehiculo->documentos->each(fn ($documento) => Storage::disk('documentos')->assertExists($documento->ruta));

    $this->get(route('vehiculos.index'))->assertOk()->assertSee('BBCL23')->assertSee('Pendiente de aprobación');
    $this->post(route('vehiculos.store'), ['patente' => 'BBCL23', 'documentos' => documentosVehiculo()])->assertSessionHasErrors('patente');
});

test('exige patente válida y todos los documentos, vigentes y en un formato permitido', function () {
    $this->actingAs(User::factory()->proveedorDe(Proveedor::factory()->create())->create());
    $documentos = documentosVehiculo();
    unset($documentos['extintores']);
    $documentos['sec']['archivo'] = UploadedFile::fake()->create('virus.html', 5, 'text/html');
    $documentos['revision_tecnica']['vence'] = now()->subDay()->format('Y-m-d');

    $this->post(route('vehiculos.store'), ['patente' => 'BBCL23-4', 'documentos' => $documentos])
        ->assertSessionHasErrors(['patente', 'documentos.sec.archivo', 'documentos.revision_tecnica.vence', 'documentos.extintores.archivo']);

    expect(Vehiculo::count())->toBe(0);
});

test('la Administración aprueba el vehículo sin cambiar la SEC de la empresa', function () {
    $proveedor = Proveedor::factory()->create(['sec_numero' => null, 'sec_vence' => null]);
    $vehiculo = Vehiculo::factory()->for($proveedor)->conDocumentos()->create();
    $admin = User::factory()->conRol(Rol::Administracion)->create();
    $this->actingAs($admin);

    $this->get(route('admin.proveedores'))->assertSee('Proveedores (1)')->assertSee($vehiculo->patente);
    Volt::test('admin.proveedores')->call('aprobarVehiculo', $vehiculo->id)->assertHasNoErrors();

    expect($vehiculo->fresh())->estado->toBe(EstadoVehiculo::Aprobado)->revisado_por_id->toBe($admin->id)
        ->and($proveedor->fresh()->sec_vence)->toBeNull();
});

test('el proveedor envía la inscripción SEC de la empresa y la Administración la aprueba', function (array $vigencia, bool $sinVencimiento) {
    $proveedor = Proveedor::factory()->create(['sec_numero' => null, 'sec_vence' => null]);
    $proveedor->forceFill(['autorregistrado' => true])->save();
    $usuario = User::factory()->proveedorDe($proveedor)->create();
    $this->actingAs($usuario);
    $archivo = fn () => UploadedFile::fake()->create('sec.pdf', 100, 'application/pdf');

    $this->post(route('vehiculos.inscripcion'), ['archivo' => $archivo(), 'numero' => 'E-1'])->assertSessionHasErrorsIn('inscripcion', 'vence');
    $this->post(route('vehiculos.inscripcion'), ['archivo' => $archivo(), 'numero' => 'E-1', ...$vigencia])->assertSessionHasNoErrors();
    $this->get(route('vehiculos.index'))->assertSee('pendiente de aprobación');
    expect($proveedor->fresh()->secVigenteAl(now()))->toBeFalse()->and(Proveedor::query()->elegibles()->count())->toBe(0);

    $inscripcion = InscripcionSec::sole();
    $this->actingAs(User::factory()->conRol(Rol::Administracion)->create());
    $this->get(route('inscripciones.archivo', $inscripcion))->assertOk();
    Volt::test('admin.proveedores')->assertSee('E-1')->call('aprobarInscripcion', $inscripcion->id)->assertHasNoErrors();

    expect($proveedor->fresh())->sec_numero->toBe('E-1')->sec_sin_vencimiento->toBe($sinVencimiento)
        ->and($proveedor->fresh()->secVigenteAl(now()->addMonth()))->toBeTrue()
        ->and(Proveedor::query()->elegibles()->count())->toBe(1);

    $this->actingAs(User::factory()->proveedorDe(Proveedor::factory()->create())->create());
    $this->get(route('inscripciones.archivo', $inscripcion))->assertForbidden();
})->with([
    'con vencimiento' => [fn () => ['vence' => now()->addYear()->format('Y-m-d')], false],
    'sin vencimiento' => [['sin_vencimiento' => '1'], true],
]);

test('una inscripción rechazada muestra el motivo y la reemplaza el siguiente envío', function () {
    $usuario = User::factory()->proveedorDe(Proveedor::factory()->create())->create();
    $enviar = fn () => $this->actingAs($usuario)->post(route('vehiculos.inscripcion'), [
        'archivo' => UploadedFile::fake()->create('sec.pdf', 100, 'application/pdf'), 'numero' => 'E-1', 'sin_vencimiento' => '1',
    ]);
    $enviar();
    $inscripcion = InscripcionSec::sole();

    $this->actingAs(User::factory()->conRol(Rol::Administracion)->create());
    Volt::test('admin.proveedores')
        ->call('rechazarInscripcion', $inscripcion->id)->assertHasErrors("inscripcion.{$inscripcion->id}")
        ->set("motivosSec.{$inscripcion->id}", 'No se lee')
        ->call('rechazarInscripcion', $inscripcion->id)->assertHasNoErrors();
    $this->actingAs($usuario)->get(route('vehiculos.index'))->assertSee('No se lee');

    $enviar();
    expect(InscripcionSec::sole()->estado)->toBe(EstadoVehiculo::Pendiente);
    Storage::disk('documentos')->assertMissing($inscripcion->ruta);
});

test('no se aprueba con documentos vencidos, incompletos o patente de otra empresa', function () {
    $this->actingAs(User::factory()->conRol(Rol::Administracion)->create());
    Vehiculo::factory()->aprobado()->create(['patente' => 'BBCL23']);
    $casos = [
        Vehiculo::factory()->create(),
        Vehiculo::factory()->conDocumentos(now()->subDay()->toDateString())->create(),
        Vehiculo::factory()->conDocumentos()->create(['patente' => 'BBCL23']),
    ];

    foreach ($casos as $vehiculo) {
        Volt::test('admin.proveedores')->call('aprobarVehiculo', $vehiculo->id)->assertHasErrors("vehiculo.{$vehiculo->id}");
        expect($vehiculo->fresh()->estado)->toBe(EstadoVehiculo::Pendiente);
    }
});

test('el rechazo exige motivo y, al corregir un documento, el vehículo vuelve a revisión', function () {
    $vehiculo = Vehiculo::factory()->conDocumentos()->create();
    $this->actingAs(User::factory()->conRol(Rol::Administracion)->create());

    Volt::test('admin.proveedores')
        ->call('rechazarVehiculo', $vehiculo->id)->assertHasErrors("vehiculo.{$vehiculo->id}")
        ->set("motivos.{$vehiculo->id}", 'Foto ilegible')
        ->call('rechazarVehiculo', $vehiculo->id)->assertHasNoErrors();

    $this->actingAs(User::factory()->proveedorDe($vehiculo->proveedor)->create());
    $this->get(route('vehiculos.index'))->assertSee('Foto ilegible');
    $anterior = $vehiculo->documento(TipoDocumento::Extintores)->ruta;
    $vacios = ['sec' => ['vence' => '', 'numero' => ''], 'revision_tecnica' => ['vence' => '']];

    $this->put(route('vehiculos.update', $vehiculo), ['documentos' => $vacios])->assertSessionHasErrorsIn("vehiculo{$vehiculo->id}", 'documentos');
    $this->put(route('vehiculos.update', $vehiculo), ['documentos' => [...$vacios, 'extintores' => documentosVehiculo()['extintores']]])
        ->assertSessionHasNoErrors();

    expect($vehiculo->fresh())->estado->toBe(EstadoVehiculo::Pendiente)->motivo_rechazo->toBeNull()
        ->and($vehiculo->documentos()->count())->toBe(3);
    Storage::disk('documentos')->assertMissing($anterior);
});

test('los vehículos y documentos de una empresa no son accesibles para otra', function () {
    $vehiculo = Vehiculo::factory()->conDocumentos()->create();
    $documento = $vehiculo->documentos()->first();

    $this->get(route('vehiculos.documento', $documento))->assertRedirect(route('login'));

    $this->actingAs(User::factory()->proveedorDe(Proveedor::factory()->create())->create());
    $this->get(route('vehiculos.documento', $documento))->assertForbidden();
    $this->put(route('vehiculos.update', $vehiculo), ['documentos' => documentosVehiculo()])->assertNotFound();
    $this->delete(route('vehiculos.destroy', $vehiculo))->assertNotFound();

    $this->actingAs(User::factory()->proveedorDe($vehiculo->proveedor)->create());
    $this->get(route('vehiculos.documento', $documento))->assertOk();

    $this->actingAs(User::factory()->conRol(Rol::Administracion)->create());
    $this->get(route('vehiculos.documento', $documento))->assertOk();
    $this->get(route('vehiculos.index'))->assertForbidden();
});

test('un camión con un documento vencido no bloquea a la empresa si tiene otro al día', function (TipoDocumento $tipo) {
    $solicitud = Solicitud::factory()->enEstado(EstadoSolicitud::Enviada)->create();
    $alDia = $solicitud->proveedor->vehiculos()->sole();
    $vencido = Vehiculo::factory()->for($solicitud->proveedor)->conDocumentos()->aprobado()->create();
    $vencido->documento($tipo)->update(['vence' => $solicitud->termino_programado->copy()->subDay()->toDateString()]);
    $proveedor = User::factory()->proveedorDe($solicitud->proveedor)->create();

    $solicitud->cambiarEstado(EstadoSolicitud::Autorizada, User::factory()->conRol(Rol::Capitania)->create());
    $this->actingAs($proveedor);

    Volt::test('solicitudes.ver', ['solicitud' => $solicitud])
        ->assertSee($alDia->patente)
        ->assertDontSee($vencido->patente)
        ->set('vehiculo_id', (string) $vencido->id)->call('elegirVehiculo')->assertHasErrors('vehiculo_id')
        ->set('vehiculo_id', (string) $alDia->id)->call('elegirVehiculo')->assertHasNoErrors();
    expect($solicitud->fresh())->vehiculo_id->toBe($alDia->id)->vehiculo_patente->toBe($alDia->patente);
})->with(TipoDocumento::cases());

test('sin ningún camión al día la Capitanía no puede autorizar', function () {
    $solicitud = Solicitud::factory()->enEstado(EstadoSolicitud::Enviada)->create();
    $documento = $solicitud->proveedor->vehiculos()->sole()->documento(TipoDocumento::RevisionTecnica);
    $documento->update(['vence' => $solicitud->termino_programado->copy()->subDay()->toDateString()]);
    $this->actingAs(User::factory()->conRol(Rol::Capitania)->create());

    Volt::test('solicitudes.ver', ['solicitud' => $solicitud])
        ->assertSee('ningún camión aprobado')
        ->call('cambiarEstado', 'autorizada')->assertHasErrors('accion');
    expect($solicitud->fresh()->estado)->toBe(EstadoSolicitud::Enviada);

    // El mismo día en que vence todavía sirve
    $documento->update(['vence' => $solicitud->termino_programado->toDateString()]);
    Volt::test('solicitudes.ver', ['solicitud' => $solicitud->fresh()])->call('cambiarEstado', 'autorizada')->assertHasNoErrors();
    expect($solicitud->fresh()->estado)->toBe(EstadoSolicitud::Autorizada);
});

test('la faena no comienza sin un camión elegido y al día', function () {
    $solicitud = Solicitud::factory()->enEstado(EstadoSolicitud::Autorizada)->create();
    $vehiculo = $solicitud->vehiculo;
    $solicitud->forceFill(['vehiculo_id' => null, 'vehiculo_patente' => null])->save();
    $comenzar = fn () => $solicitud->fresh()->cambiarEstado(EstadoSolicitud::EnFaena, $solicitud->persona);

    expect($comenzar)->toThrow(TransicionNoPermitida::class, 'aún no indica');

    $solicitud->asignarVehiculo($vehiculo->id, User::factory()->proveedorDe($solicitud->proveedor)->create());
    $vehiculo->dejarPendiente();
    expect($comenzar)->toThrow(TransicionNoPermitida::class, 'ya no está aprobado');

    $vehiculo->aprobar(User::factory()->create());
    $comenzar();
    expect($solicitud->fresh()->estado)->toBe(EstadoSolicitud::EnFaena);
});

test('solo el proveedor asignado elige el camión, y solo entre los suyos', function () {
    $solicitud = Solicitud::factory()->enEstado(EstadoSolicitud::Autorizada)->create();
    $otro = Vehiculo::factory()->conDocumentos()->aprobado()->create();

    expect(fn () => $solicitud->asignarVehiculo($otro->id, User::factory()->proveedorDe($otro->proveedor)->create()))->toThrow(TransicionNoPermitida::class)
        ->and(fn () => $solicitud->asignarVehiculo($otro->id, User::factory()->proveedorDe($solicitud->proveedor)->create()))->toThrow(TransicionNoPermitida::class)
        ->and(fn () => $solicitud->asignarVehiculo($solicitud->vehiculo_id, User::factory()->conRol(Rol::Capitania)->create()))->toThrow(TransicionNoPermitida::class);
});

test('al eliminar un camión, la faena pendiente queda sin camión y la terminada conserva la patente', function () {
    $pendiente = Solicitud::factory()->enEstado(EstadoSolicitud::Autorizada)->create();
    $vehiculo = $pendiente->vehiculo;
    $terminada = Solicitud::factory()->enEstado(EstadoSolicitud::Terminada)->for($pendiente->proveedor)->create();
    $terminada->forceFill(['vehiculo_id' => $vehiculo->id, 'vehiculo_patente' => $vehiculo->patente])->save();
    $this->actingAs(User::factory()->proveedorDe($pendiente->proveedor)->create());

    $this->delete(route('vehiculos.destroy', $vehiculo))->assertRedirect();

    expect($pendiente->fresh()->vehiculo_patente)->toBeNull()
        ->and($terminada->fresh())->vehiculo_id->toBeNull()->vehiculo_patente->toBe($vehiculo->patente);
});

test('eliminar un vehículo borra sus archivos', function () {
    $vehiculo = Vehiculo::factory()->conDocumentos()->create();
    $rutas = $vehiculo->documentos()->pluck('ruta')->all();
    $this->actingAs(User::factory()->proveedorDe($vehiculo->proveedor)->create());

    $this->delete(route('vehiculos.destroy', $vehiculo))->assertRedirect(route('vehiculos.index'));

    expect(Vehiculo::count())->toBe(0)->and(VehiculoDocumento::count())->toBe(0);
    Storage::disk('documentos')->assertMissing($rutas);
});

test('el proveedor sigue viendo sus faenas y las marca terminadas', function () {
    $solicitud = Solicitud::factory()->enEstado(EstadoSolicitud::Autorizada)->create();
    $this->actingAs(User::factory()->proveedorDe($solicitud->proveedor)->create());

    $this->get(route('solicitudes.index'))->assertSee('Mis vehículos')->assertSee('Pendiente');
    Volt::test('solicitudes.ver', ['solicitud' => $solicitud])->call('cambiarEstado', 'terminada')->assertHasNoErrors();
});
