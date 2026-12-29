<?php

use App\Enums\Rol;
use App\Models\Proveedor;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Livewire\Volt\Volt;

test('solo la Administración entra a cuentas y proveedores', function (Rol $rol) {
    $this->actingAs(User::factory()->conRol($rol)->create());

    $this->get(route('admin.cuentas'))->assertForbidden();
    $this->get(route('admin.proveedores'))->assertForbidden();
})->with([Rol::Capitania, Rol::Proveedor]);

test('la Administración crea una cuenta de proveedor con contraseña temporal', function () {
    $proveedor = Proveedor::factory()->create();
    $this->actingAs(User::factory()->conRol(Rol::Administracion)->create());

    $componente = Volt::test('admin.cuentas')
        ->set('name', 'Operador Combustibles')
        ->set('email', 'operador@ejemplo.cl')
        ->set('rol', 'proveedor')
        ->call('guardar')
        ->assertHasErrors('proveedor_id')
        ->set('proveedor_id', (string) $proveedor->id)
        ->call('guardar')
        ->assertHasNoErrors();

    $usuario = User::where('email', 'operador@ejemplo.cl')->sole();
    expect($usuario->rol)->toBe(Rol::Proveedor)
        ->and($usuario->proveedor_id)->toBe($proveedor->id)
        ->and(Hash::check($componente->get('claveTemporal'), $usuario->password))->toBeTrue();
});

test('no se pueden crear cuentas de armador ni de capitán', function () {
    $this->actingAs(User::factory()->conRol(Rol::Administracion)->create());

    Volt::test('admin.cuentas')
        ->set('name', 'X')
        ->set('email', 'x@ejemplo.cl')
        ->set('rol', 'armador')
        ->call('guardar')
        ->assertHasErrors('rol');
});

test('la Administración no puede quitarse su propio rol', function () {
    $admin = User::factory()->conRol(Rol::Administracion)->create();
    $this->actingAs($admin);

    Volt::test('admin.cuentas')
        ->call('editar', $admin->id)
        ->set('rol', 'capitania')
        ->call('guardar')
        ->assertHasErrors('rol');

    expect($admin->fresh()->rol)->toBe(Rol::Administracion);
});

test('la Administración registra un proveedor con RUT válido', function () {
    $this->actingAs(User::factory()->conRol(Rol::Administracion)->create());

    Volt::test('admin.proveedores')
        ->set('razon_social', 'Petróleos Lebu SpA')
        ->set('rut', '761234560')
        ->set('sec_vence', now()->addYear()->format('Y-m-d'))
        ->call('guardar')
        ->assertHasNoErrors();

    expect(Proveedor::sole()->rut)->toBe('76.123.456-0');

    Volt::test('admin.proveedores')
        ->set('razon_social', 'Otro')
        ->set('rut', '76.123.456-1')
        ->call('guardar')
        ->assertHasErrors('rut');
});

test('los mensajes de validación están en español', function () {
    $this->actingAs(User::factory()->conRol(Rol::Administracion)->create());

    Volt::test('admin.proveedores')
        ->call('guardar')
        ->assertSee('El campo razón social es obligatorio.');
});

test('el comando crea la primera cuenta de Administración', function () {
    $this->artisan('acppal:crear-admin', ['email' => 'jefe@puerto.cl', 'nombre' => 'Jefe de Puerto'])
        ->assertSuccessful();

    expect(User::where('email', 'jefe@puerto.cl')->sole()->rol)->toBe(Rol::Administracion);
});
