<?php

use App\Enums\Rol;
use App\Models\User;

test('todos los campos de RUT usan el formato y el aviso automáticos', function () {
    $this->get(route('portal.ingresar'))->assertSee('data-rut', false)->assertSee('id="rut-alerta"', false);
    $this->get(route('proveedor.ingresar'))->assertSee('data-rut', false);
    expect(substr_count($this->get(route('proveedor.registro'))->getContent(), 'data-rut='))->toBe(2);

    $this->actingAs(User::factory()->conRol(Rol::Administracion)->create());
    $this->get(route('admin.proveedores'))->assertSee('data-rut', false);
});
