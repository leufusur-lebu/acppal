<?php

use App\Http\Controllers\VehiculoController;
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
    });

    // Proveedores: ingreso con RUT de la empresa y contraseña, o registro
    Route::middleware(['guest', 'throttle:60,1'])->group(function () {
        Volt::route('proveedores', 'proveedor.ingresar')->name('proveedor.ingresar');
        Volt::route('proveedores/registro', 'proveedor.registro')->name('proveedor.registro');
    });

    // Capitanía, Administración del puerto y proveedores
    Route::middleware('auth')->group(function () {
        Route::get('dashboard', fn () => redirect()->route('solicitudes.index'))->name('dashboard');

        Volt::route('solicitudes', 'solicitudes.index')->name('solicitudes.index');
        Volt::route('solicitudes/{solicitud}', 'solicitudes.ver')->name('solicitudes.ver');

        Route::middleware('can:proveedor')->group(function () {
            Route::get('mis-vehiculos', [VehiculoController::class, 'index'])->name('vehiculos.index');
            Route::post('mis-vehiculos', [VehiculoController::class, 'store'])->name('vehiculos.store');
            Route::post('mis-vehiculos/inscripcion', [VehiculoController::class, 'inscripcion'])->name('vehiculos.inscripcion');
            Route::put('mis-vehiculos/{vehiculo}', [VehiculoController::class, 'update'])->name('vehiculos.update');
            Route::delete('mis-vehiculos/{vehiculo}', [VehiculoController::class, 'destroy'])->name('vehiculos.destroy');
        });
        Route::get('inscripciones/{inscripcion}', [VehiculoController::class, 'archivoInscripcion'])->name('inscripciones.archivo');
        Route::get('documentos/{documento}', [VehiculoController::class, 'documento'])->name('vehiculos.documento');

        Volt::route('admin/cuentas', 'admin.cuentas')->middleware('can:administrar')->name('admin.cuentas');
        Volt::route('admin/proveedores', 'admin.proveedores')->middleware('can:administrar')->name('admin.proveedores');

        Route::view('profile', 'profile')->name('profile');
    });

    require __DIR__.'/auth.php';
});
