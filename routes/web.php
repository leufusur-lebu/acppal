<?php

use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

Route::prefix(config('app.prefijo'))->group(function () {

    // Portal público para armadores y capitanes: sin cuenta, con RUT, matrícula y captcha
    Route::middleware('throttle:60,1')->group(function () {
        Volt::route('/', 'portal.ingresar')->name('portal.ingresar');
        Volt::route('solicitar/formulario', 'portal.formulario')->name('portal.formulario');
        Volt::route('solicitar/mis-solicitudes', 'portal.solicitudes')->name('portal.solicitudes');
        Volt::route('solicitar/{solicitud}/corregir', 'portal.formulario')->name('portal.corregir');
        Volt::route('solicitar/{solicitud}', 'portal.ver')->name('portal.ver');

        // Proveedores: sin cuenta, con el RUT de la empresa y la patente de un vehículo aprobado
        Volt::route('proveedores', 'proveedor.ingresar')->name('proveedor.ingresar');
        Volt::route('proveedores/faenas', 'proveedor.faenas')->name('proveedor.faenas');
        Volt::route('proveedores/faenas/{solicitud}', 'proveedor.ver')->name('proveedor.ver');
    });

    // Capitanía y Administración del puerto (y proveedores con cuenta antigua)
    Route::middleware('auth')->group(function () {
        Route::get('dashboard', fn () => redirect()->route('solicitudes.index'))->name('dashboard');

        Volt::route('solicitudes', 'solicitudes.index')->name('solicitudes.index');
        Volt::route('solicitudes/{solicitud}', 'solicitudes.ver')->name('solicitudes.ver');

        Volt::route('admin/cuentas', 'admin.cuentas')->middleware('can:administrar')->name('admin.cuentas');
        Volt::route('admin/proveedores', 'admin.proveedores')->middleware('can:administrar')->name('admin.proveedores');

        Route::view('profile', 'profile')->name('profile');
    });

    require __DIR__.'/auth.php';
});
