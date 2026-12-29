<?php

use App\Enums\EstadoSolicitud;
use App\Enums\EstadoVehiculo;
use App\Enums\Rol;
use App\Enums\TipoDocumento;
use App\Models\Proveedor;
use App\Models\Solicitud;
use App\Models\User;
use App\Models\Vehiculo;
use App\Models\VehiculoDocumento;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;

beforeEach(fn () => Storage::fake(VehiculoDocumento::DISCO));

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

test('la Administración aprueba el vehículo y la SEC pasa a la empresa', function () {
    $proveedor = Proveedor::factory()->create(['sec_numero' => null, 'sec_vence' => null]);
    $proveedor->forceFill(['autorregistrado' => true])->save();
    $vehiculo = Vehiculo::factory()->for($proveedor)->conDocumentos()->create();
    expect(Proveedor::query()->elegibles()->count())->toBe(0);
    $admin = User::factory()->conRol(Rol::Administracion)->create();
    $this->actingAs($admin);

    $this->get(route('admin.proveedores'))->assertSee('Proveedores (1)')->assertSee($vehiculo->patente);
    Volt::test('admin.proveedores')->call('aprobarVehiculo', $vehiculo->id)->assertHasNoErrors();

    expect($vehiculo->fresh())->estado->toBe(EstadoVehiculo::Aprobado)->revisado_por_id->toBe($admin->id)
        ->and($proveedor->fresh())->sec_numero->toBe('SEC-00001')
        ->and($proveedor->fresh()->secVigenteAl(now()->addMonth()))->toBeTrue()
        ->and(Proveedor::query()->elegibles()->count())->toBe(1);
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

test('cualquier documento vencido a la fecha de la faena bloquea la autorización', function (TipoDocumento $tipo) {
    $solicitud = Solicitud::factory()->enEstado(EstadoSolicitud::Enviada)->create();
    Vehiculo::factory()->for($solicitud->proveedor)->conDocumentos()->aprobado()->create();
    $vehiculo = Vehiculo::factory()->for($solicitud->proveedor)->conDocumentos()->aprobado()->create(['patente' => 'BBCL23']);
    $documento = $vehiculo->documento($tipo);
    $documento->update(['vence' => $solicitud->termino_programado->copy()->subDay()->toDateString()]);
    $this->actingAs(User::factory()->conRol(Rol::Capitania)->create());

    Volt::test('solicitudes.ver', ['solicitud' => $solicitud])
        ->assertSee("BBCL23, {$tipo->etiqueta()}")
        ->call('cambiarEstado', 'autorizada')
        ->assertHasErrors('accion');
    expect($solicitud->fresh()->estado)->toBe(EstadoSolicitud::Enviada);

    // Pendiente sigue bloqueando; el mismo día de la faena todavía está vigente
    $vehiculo->dejarPendiente();
    expect($solicitud->proveedor->documentosVencidosAl($solicitud->termino_programado))->toHaveCount(1);
    $documento->update(['vence' => $solicitud->termino_programado->toDateString()]);

    Volt::test('solicitudes.ver', ['solicitud' => $solicitud->fresh()])
        ->call('cambiarEstado', 'autorizada')
        ->assertHasNoErrors();
    expect($solicitud->fresh()->estado)->toBe(EstadoSolicitud::Autorizada);
})->with(TipoDocumento::cases());

test('un vehículo rechazado con documentos vencidos no bloquea y el proveedor ve el aviso de los demás', function () {
    $vencido = now()->subDay()->toDateString();
    $vehiculo = Vehiculo::factory()->conDocumentos($vencido)->create();
    $this->actingAs(User::factory()->proveedorDe($vehiculo->proveedor)->create());

    $this->get(route('vehiculos.index'))->assertSee('mientras tengas documentos vencidos');

    $vehiculo->rechazar(User::factory()->create(), 'Vencido');
    expect($vehiculo->proveedor->documentosVencidosAl(now()))->toHaveCount(0);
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
