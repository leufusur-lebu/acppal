<?php

use App\Enums\Rol;
use App\Models\User;
use App\Support\Rut;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

/**
 * Ingreso de proveedores: RUT de la empresa y contraseña.
 */
new #[Layout('layouts.portal')] class extends Component
{
    public string $rut = '';
    public string $password = '';

    public function ingresar(): void
    {
        $this->validate(['rut' => ['required', 'string'], 'password' => ['required', 'string']]);
        $rut = Rut::normalizar($this->rut);

        if ($rut === null) {
            $this->addError('rut', 'El RUT no es válido.');

            return;
        }

        // Por conexión y RUT, y un tope por RUT para intentos repartidos entre varias conexiones
        $limites = ['proveedor:'.$rut.'|'.request()->ip() => [5, 60], 'proveedor:'.$rut => [50, 3600]];

        foreach ($limites as $clave => [$maximo]) {
            if (RateLimiter::tooManyAttempts($clave, $maximo)) {
                $minutos = (int) ceil(RateLimiter::availableIn($clave) / 60);
                $this->addError('rut', "Demasiados intentos. Vuelve a intentarlo en {$minutos} min.");

                return;
            }
        }

        // La Administración puede haber creado más de una cuenta para la misma empresa
        $usuario = User::query()
            ->where('rol', Rol::Proveedor)
            ->whereHas('proveedor', fn ($q) => $q->where('rut', $rut))
            ->get()
            ->first(fn (User $usuario) => Hash::check($this->password, $usuario->password));

        if ($usuario === null) {
            foreach ($limites as $clave => [, $segundos]) {
                RateLimiter::hit($clave, $segundos);
            }

            $this->reset('password');
            $this->addError('rut', 'El RUT o la contraseña no son correctos.');

            return;
        }

        foreach (array_keys($limites) as $clave) {
            RateLimiter::clear($clave);
        }

        Auth::login($usuario);
        session()->regenerate();
        $this->redirectRoute($usuario->proveedor->vehiculos()->exists() ? 'solicitudes.index' : 'vehiculos.index', navigate: true);
    }
}; ?>

<div class="max-w-md mx-auto space-y-6">
    <div>
        <h1 class="text-2xl font-semibold">Ingreso de proveedores de combustible</h1>
        <p class="mt-1 text-sm text-gray-600">Entra con el RUT de la empresa y tu contraseña.</p>
    </div>

    <form wire:submit="ingresar" class="bg-white shadow-sm sm:rounded-lg p-6 space-y-5">
        <div>
            <x-input-label for="rut" value="RUT del proveedor" />
            <x-text-input id="rut" wire:model="rut" placeholder="76.123.456-0" autocomplete="username" class="mt-1 block w-full" autofocus />
            <x-input-error :messages="$errors->get('rut')" class="mt-2" />
        </div>
        <div>
            <x-input-label for="password" value="Contraseña" />
            <x-text-input id="password" type="password" wire:model="password" autocomplete="current-password" class="mt-1 block w-full" />
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
            <p class="mt-1 text-xs text-gray-500">Si la olvidaste, pide una nueva a la Administración del puerto.</p>
        </div>
        <x-primary-button class="w-full justify-center">Ingresar</x-primary-button>
    </form>

    <div class="bg-white shadow-sm sm:rounded-lg p-6 text-center space-y-3">
        <p class="text-sm text-gray-600">¿Tu empresa aún no está registrada?</p>
        <a href="{{ route('proveedor.registro') }}" wire:navigate
           class="inline-flex w-full justify-center items-center px-4 py-2 border border-gray-300 rounded-md text-xs font-semibold text-gray-700 uppercase tracking-widest hover:bg-gray-50">
            Registrarse como proveedor
        </a>
    </div>
</div>
