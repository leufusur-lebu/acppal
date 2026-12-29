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

test('la Administración crea una cuenta de Capitanía con contraseña temporal', function () {
    $this->actingAs(User::factory()->conRol(Rol::Administracion)->create());

    $componente = Volt::test('admin.cuentas')
        ->set('name', 'Guardia Capitanía')
        ->set('email', 'guardia@ejemplo.cl')
        ->set('rol', 'capitania')
        ->call('guardar')
        ->assertHasNoErrors();

    $usuario = User::where('email', 'guardia@ejemplo.cl')->sole();
    expect($usuario->rol)->toBe(Rol::Capitania)
        ->and(Hash::check($componente->get('claveTemporal'), $usuario->password))->toBeTrue();
});

test('no se crean cuentas nuevas de proveedor, pero las antiguas se pueden editar', function () {
    $antigua = User::factory()->proveedorDe(Proveedor::factory()->create())->create();
    $this->actingAs(User::factory()->conRol(Rol::Administracion)->create());

    Volt::test('admin.cuentas')
        ->set('name', 'Operador')
        ->set('email', 'operador@ejemplo.cl')
        ->set('rol', 'proveedor')
        ->set('proveedor_id', (string) $antigua->proveedor_id)
        ->call('guardar')
        ->assertHasErrors('rol');

    Volt::test('admin.cuentas')
        ->call('editar', $antigua->id)
        ->set('name', 'Nombre corregido')
        ->call('guardar')
        ->assertHasNoErrors();

    expect($antigua->fresh())->name->toBe('Nombre corregido')->rol->toBe(Rol::Proveedor);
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
