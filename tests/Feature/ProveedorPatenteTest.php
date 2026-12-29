<?php

use App\Enums\EstadoSolicitud;
use App\Enums\Rol;
use App\Models\Proveedor;
use App\Models\Solicitud;
use App\Models\User;
use App\Models\Vehiculo;
use App\Support\PortalProveedor;
use Livewire\Volt\Volt;

function ingresarProveedor(string $rut, string $patente)
{
    $componente = Volt::test('proveedor.ingresar');

    return $componente->set('rut', $rut)
        ->set('patente', $patente)
        ->set('captcha', (string) session('portal.captcha'))
        ->call('ingresar');
}

test('normaliza patentes chilenas y rechaza las que no lo son', function (string $valor, ?string $esperada) {
    expect(Vehiculo::normalizarPatente($valor))->toBe($esperada);
})->with([
    ['bbcl-23', 'BBCL23'],
    ['BB·CL·23', 'BBCL23'],
    [' ab 1234 ', 'AB1234'],
    ['BBC12', 'BBC12'],
    ['BBCL23-4', null],
    ['1234', null],
    ['', null],
]);

test('la Administración también puede enrolar varias patentes a un proveedor y puede quitarlas', function () {
    $this->actingAs(User::factory()->conRol(Rol::Administracion)->create());

    Volt::test('admin.proveedores')
        ->set('razon_social', 'Petróleos Lebu SpA')
        ->set('rut', '761234560')
        ->set('patente', 'bbcl-23')
        ->call('agregarPatente')
        ->assertSet('patentes', ['BBCL23'])
        ->set('patente', 'AB 1234') // escrita sin presionar Agregar
        ->call('guardar')
        ->assertHasNoErrors()
        ->assertSee('AB1234');

    $proveedor = Proveedor::sole();
    expect($proveedor->vehiculos->pluck('patente')->all())->toBe(['AB1234', 'BBCL23']);

    Volt::test('admin.proveedores')
        ->call('editar', $proveedor->id)
        ->call('quitarPatente', 'AB1234')
        ->call('guardar')
        ->assertHasNoErrors();

    expect($proveedor->vehiculos()->pluck('patente')->all())->toBe(['BBCL23']);
});

test('una patente no puede quedar enrolada a dos proveedores', function () {
    $vehiculo = Vehiculo::factory()->create(['patente' => 'BBCL23']);
    $otro = Proveedor::factory()->create(['rut' => '76.123.456-0']);
    $this->actingAs(User::factory()->conRol(Rol::Administracion)->create());

    Volt::test('admin.proveedores')
        ->call('editar', $otro->id)
        ->set('patente', 'BBCL23')
        ->call('guardar')
        ->assertHasErrors('patente')
        ->assertSee($vehiculo->proveedor->razon_social);

    expect($otro->vehiculos()->count())->toBe(0);
});

test('el proveedor ingresa con su RUT y cualquiera de sus patentes', function (string $patente) {
    $proveedor = Proveedor::factory()->create(['rut' => '76.123.456-0']);
    Vehiculo::factory()->for($proveedor)->create(['patente' => 'BBCL23']);
    Vehiculo::factory()->for($proveedor)->create(['patente' => 'AB1234']);

    ingresarProveedor('76123456-0', $patente)
        ->assertHasNoErrors()
        ->assertRedirect(route('proveedor.faenas'));

    expect(PortalProveedor::vehiculo()->proveedor_id)->toBe($proveedor->id);
})->with(['bbcl 23', 'AB-1234']);

test('una patente nueva queda pendiente y solo da acceso cuando la Administración la aprueba', function () {
    $proveedor = Proveedor::factory()->create(['rut' => '76.123.456-0']);

    ingresarProveedor('76.123.456-0', 'bbcl-23')
        ->assertNoRedirect()
        ->assertSet('paso', 'enrolar')
        ->call('solicitarEnrolamiento')
        ->assertHasErrors('contacto')
        ->set('contacto', 'Ana Rojas, +56911112222')
        ->call('solicitarEnrolamiento')
        ->assertHasNoErrors()
        ->assertSet('paso', 'pendiente');

    $vehiculo = $proveedor->vehiculos()->sole();
    expect($vehiculo->estaAprobado())->toBeFalse();

    ingresarProveedor('76.123.456-0', 'BBCL23')->assertNoRedirect()->assertSet('paso', 'pendiente');
    expect(PortalProveedor::vehiculo())->toBeNull();

    $admin = User::factory()->conRol(Rol::Administracion)->create();
    $this->actingAs($admin);
    $this->get(route('admin.proveedores'))->assertSee('Proveedores (1)');
    Volt::test('admin.proveedores')
        ->assertSee('Ana Rojas, +56911112222')
        ->call('aprobarPatente', $vehiculo->id)
        ->assertHasNoErrors();
    expect($vehiculo->fresh())->estaAprobado()->toBeTrue()->aprobado_por_id->toBe($admin->id);

    ingresarProveedor('76.123.456-0', 'BBCL23')->assertRedirect(route('proveedor.faenas'));
});

test('la Administración rechaza una patente pendiente', function () {
    $vehiculo = Vehiculo::factory()->pendiente()->create();
    $this->actingAs(User::factory()->conRol(Rol::Administracion)->create());

    Volt::test('admin.proveedores')->call('rechazarPatente', $vehiculo->id)->assertHasNoErrors();

    expect(Vehiculo::count())->toBe(0);
});

test('no se aprueba una patente que ya está aprobada para otra empresa', function () {
    Vehiculo::factory()->create(['patente' => 'BBCL23']);
    $pendiente = Vehiculo::factory()->pendiente()->create(['patente' => 'BBCL23']);
    $this->actingAs(User::factory()->conRol(Rol::Administracion)->create());

    Volt::test('admin.proveedores')->call('aprobarPatente', $pendiente->id)->assertHasErrors('pendientes');

    expect($pendiente->fresh()->estaAprobado())->toBeFalse();
});

test('guardar una empresa no toca sus patentes pendientes', function () {
    $vehiculo = Vehiculo::factory()->pendiente()->create();
    $this->actingAs(User::factory()->conRol(Rol::Administracion)->create());

    Volt::test('admin.proveedores')
        ->call('editar', $vehiculo->proveedor_id)
        ->set('rut', '76.123.456-0')
        ->call('guardar')
        ->assertHasNoErrors();

    expect($vehiculo->fresh())->not->toBeNull()->estaAprobado()->toBeFalse();
});

test('desde dentro el proveedor agrega más patentes, que quedan pendientes', function () {
    $vehiculo = Vehiculo::factory()->create();
    PortalProveedor::iniciar($vehiculo);

    Volt::test('proveedor.faenas')
        ->set('patente', 'ab 1234')
        ->call('agregarPatente')
        ->assertHasNoErrors()
        ->assertSee('Pendiente de aprobación')
        ->set('patente', 'AB1234')
        ->call('agregarPatente')
        ->assertHasErrors('patente');

    $nueva = $vehiculo->proveedor->vehiculos()->where('patente', 'AB1234')->sole();
    expect($nueva->estaAprobado())->toBeFalse();
});

test('no ingresa con la patente de otra empresa, un RUT sin registrar o un captcha incorrecto', function () {
    $proveedor = Proveedor::factory()->create(['rut' => '76.123.456-0']);
    Vehiculo::factory()->for($proveedor)->create(['patente' => 'BBCL23']);
    Vehiculo::factory()->create(['patente' => 'AB1234']);

    ingresarProveedor('76.123.456-0', 'AB1234')->assertNoRedirect()->assertSet('paso', 'enrolar');
    ingresarProveedor('12.345.678-5', 'BBCL23')->assertHasErrors('rut');
    Volt::test('proveedor.ingresar')
        ->set('rut', '76.123.456-0')
        ->set('patente', 'BBCL23')
        ->set('captcha', '999')
        ->call('ingresar')
        ->assertHasErrors('captcha');

    expect(PortalProveedor::vehiculo())->toBeNull();
});

test('se bloquea tras muchos intentos fallidos', function () {
    $proveedor = Proveedor::factory()->create(['rut' => '76.123.456-0']);
    Vehiculo::factory()->for($proveedor)->create(['patente' => 'BBCL23']);

    foreach (range(1, 10) as $i) {
        ingresarProveedor('76.123.456-0', 'ZZZZ99')->assertSet('paso', 'enrolar');
    }

    ingresarProveedor('76.123.456-0', 'BBCL23')->assertHasErrors('rut');
    expect(PortalProveedor::vehiculo())->toBeNull();
});

test('ve solo las faenas autorizadas de su empresa', function () {
    $propia = Solicitud::factory()->enEstado(EstadoSolicitud::Autorizada)->create(['sitio' => 'Sitio propio']);
    $enviada = Solicitud::factory()->enEstado(EstadoSolicitud::Enviada)->create(['proveedor_id' => $propia->proveedor_id, 'sitio' => 'Sin autorizar']);
    $ajena = Solicitud::factory()->enEstado(EstadoSolicitud::Autorizada)->create(['sitio' => 'Sitio ajeno']);
    PortalProveedor::iniciar(Vehiculo::factory()->for($propia->proveedor)->create());

    $this->get(route('proveedor.faenas'))->assertOk()
        ->assertSee('Sitio propio')
        ->assertSee('Pendiente')
        ->assertDontSee('Sin autorizar')
        ->assertDontSee('Sitio ajeno');
    $this->get(route('proveedor.ver', $propia))->assertOk();
    $this->get(route('proveedor.ver', $enviada))->assertForbidden();
    $this->get(route('proveedor.ver', $ajena))->assertForbidden();
});

test('marca la faena terminada y la patente queda en el historial', function () {
    $solicitud = Solicitud::factory()->enEstado(EstadoSolicitud::EnFaena)->create();
    $vehiculo = Vehiculo::factory()->for($solicitud->proveedor)->create(['patente' => 'BBCL23']);
    PortalProveedor::iniciar($vehiculo);

    Volt::test('proveedor.ver', ['solicitud' => $solicitud])
        ->call('terminar')
        ->assertHasNoErrors()
        ->assertSee('Proveedor, patente BBCL23');

    $vehiculo->delete();
    expect($solicitud->fresh()->estado)->toBe(EstadoSolicitud::Terminada)
        ->and($solicitud->historial()->first()->autor())->toBe('Proveedor, patente BBCL23');
});

test('al retirar la patente se corta el acceso', function () {
    $solicitud = Solicitud::factory()->enEstado(EstadoSolicitud::Autorizada)->create();
    $vehiculo = Vehiculo::factory()->for($solicitud->proveedor)->create();
    PortalProveedor::iniciar($vehiculo);
    $abierta = Volt::test('proveedor.ver', ['solicitud' => $solicitud]);

    $vehiculo->delete();

    $abierta->call('terminar')->assertForbidden();
    expect($solicitud->fresh()->estado)->toBe(EstadoSolicitud::Autorizada);
});

test('sin una patente aprobada las faenas llevan al ingreso', function () {
    $solicitud = Solicitud::factory()->enEstado(EstadoSolicitud::Autorizada)->create();
    PortalProveedor::iniciar(Vehiculo::factory()->for($solicitud->proveedor)->pendiente()->create());

    $this->get(route('proveedor.faenas'))->assertRedirect(route('proveedor.ingresar'));
    $this->get(route('proveedor.ver', $solicitud))->assertRedirect(route('proveedor.ingresar'));
});
