<?php

use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

Route::redirect('/', '/solicitudes');

Route::middleware('auth')->group(function () {
    Route::redirect('dashboard', '/solicitudes')->name('dashboard');

    Volt::route('solicitudes', 'solicitudes.index')->name('solicitudes.index');
    Volt::route('solicitudes/crear', 'solicitudes.formulario')->name('solicitudes.crear');
    Volt::route('solicitudes/{solicitud}/editar', 'solicitudes.formulario')->name('solicitudes.editar');
    Volt::route('solicitudes/{solicitud}', 'solicitudes.ver')->name('solicitudes.ver');

    Route::view('profile', 'profile')->name('profile');
});

require __DIR__.'/auth.php';
