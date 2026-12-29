<?php

namespace App\Providers;

use App\Enums\Rol;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Publicada bajo una ruta (APP_PREFIX=ACPPAL para leufusur.com/ACPPAL): las rutas de Livewire
        // también deben vivir bajo ese prefijo, porque el navegador las llama con ruta absoluta.
        if ($prefijo = config('app.prefijo')) {
            Livewire::setUpdateRoute(fn ($handle) => Route::post("/{$prefijo}/livewire/update", $handle)->middleware('web'));
            Livewire::setScriptRoute(fn ($handle) => Route::get("/{$prefijo}/livewire/livewire.js", $handle));
        }

        // Solo la Administración del puerto gestiona cuentas y proveedores
        Gate::define('administrar', fn (User $user) => $user->rol === Rol::Administracion);

        // Cuentas de una empresa proveedora: ingresan sus vehículos y documentos
        Gate::define('proveedor', fn (User $user) => $user->rol === Rol::Proveedor && $user->proveedor_id !== null);
    }
}
