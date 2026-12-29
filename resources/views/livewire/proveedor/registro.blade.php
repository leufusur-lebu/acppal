<?php

use App\Enums\Rol;
use App\Models\Proveedor;
use App\Models\User;
use App\Support\Captcha;
use App\Support\Rut;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

/**
 * Registro de una empresa proveedora con su representante. Entra de inmediato, pero no se le pueden
 * autorizar faenas hasta que la Administración apruebe un vehículo con su autorización SEC.
 */
new #[Layout('layouts.portal')] class extends Component
{
    public string $rut = '';
    public string $razon_social = '';
    public string $representante_rut = '';
    public string $representante_nombres = '';
    public string $representante_apellidos = '';
    public string $email = '';
    public string $telefono = '';
    public string $password = '';
    public string $password_confirmation = '';

    /** Pregunta de la suma, o null cuando se usa Turnstile. */
    public ?string $pregunta = null;
    public string $captcha = '';

    public function mount(): void
    {
        $this->pregunta = Captcha::nueva();
    }

    public function registrar(): void
    {
        $this->rut = Rut::normalizar($this->rut) ?? $this->rut;
        $this->representante_rut = Rut::normalizar($this->representante_rut) ?? $this->representante_rut;
        $this->email = mb_strtolower(trim($this->email));

        $rutValido = function (string $atributo, mixed $valor, Closure $fallar): void {
            if (Rut::normalizar($valor) === null) {
                $fallar('El RUT no es válido. Revisa el número y el dígito verificador.');
            }
        };

        $datos = $this->validate([
            'rut' => ['required', 'bail', $rutValido, Rule::unique('proveedores', 'rut')],
            'razon_social' => ['required', 'string', 'max:255'],
            'representante_rut' => ['required', 'bail', $rutValido],
            'representante_nombres' => ['required', 'string', 'max:100'],
            'representante_apellidos' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'telefono' => ['required', 'string', 'max:30'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
            'captcha' => ['required'],
        ], [
            'rut.unique' => 'Este RUT ya está registrado. Ingresa con tu contraseña o pide acceso a la Administración del puerto.',
        ]);

        if (! Captcha::verificar($this->captcha)) {
            $this->captcha = '';
            $this->pregunta = Captcha::nueva();
            $this->dispatch('captcha-reiniciar');
            $this->addError('captcha', $this->pregunta
                ? 'El resultado no es correcto. Responde la nueva pregunta.'
                : 'La verificación falló. Inténtalo de nuevo.');

            return;
        }

        $usuario = DB::transaction(function () use ($datos) {
            $proveedor = new Proveedor(collect($datos)->only([
                'rut', 'razon_social', 'telefono', 'representante_rut', 'representante_nombres', 'representante_apellidos',
            ])->all());
            $proveedor->forceFill(['autorregistrado' => true])->save();

            return User::create([
                'name' => "{$datos['representante_nombres']} {$datos['representante_apellidos']}",
                'email' => $datos['email'],
                'password' => $datos['password'],
                'rol' => Rol::Proveedor,
                'proveedor_id' => $proveedor->id,
            ]);
        });

        Auth::login($usuario);
        session()->regenerate();
        session()->flash('estado', 'Registro completo. Ahora ingresa tus vehículos y sus documentos.');
        $this->redirectRoute('vehiculos.index', navigate: true);
    }
}; ?>

<div class="max-w-2xl mx-auto space-y-6">
    <div>
        <a href="{{ route('proveedor.ingresar') }}" wire:navigate class="text-sm text-indigo-600 hover:underline">Ya tengo cuenta</a>
        <h1 class="text-2xl font-semibold">Registrarse como proveedor</h1>
        <p class="mt-1 text-sm text-gray-600">Al terminar podrás ingresar tus vehículos y su documentación.</p>
    </div>

    <form wire:submit="registrar" class="bg-white shadow-sm sm:rounded-lg p-6 space-y-6">
        <fieldset class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <legend class="mb-3 font-medium text-gray-900">Empresa</legend>
            <div>
                <x-input-label for="rut" value="RUT de la empresa o proveedor" />
                <x-text-input id="rut" wire:model="rut" placeholder="76.123.456-0" class="mt-1 block w-full" />
                <x-input-error :messages="$errors->get('rut')" class="mt-2" />
            </div>
            <div>
                <x-input-label for="razon_social" value="Nombre de la empresa" />
                <x-text-input id="razon_social" wire:model="razon_social" autocomplete="organization" class="mt-1 block w-full" />
                <x-input-error :messages="$errors->get('razon_social')" class="mt-2" />
            </div>
        </fieldset>

        <fieldset class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <legend class="mb-3 font-medium text-gray-900">Representante</legend>
            <div class="sm:col-span-2">
                <x-input-label for="representante_rut" value="RUT del representante" />
                <x-text-input id="representante_rut" wire:model="representante_rut" placeholder="12.345.678-5" class="mt-1 block w-full" />
                <x-input-error :messages="$errors->get('representante_rut')" class="mt-2" />
            </div>
            <div>
                <x-input-label for="representante_nombres" value="Nombres" />
                <x-text-input id="representante_nombres" wire:model="representante_nombres" autocomplete="given-name" class="mt-1 block w-full" />
                <x-input-error :messages="$errors->get('representante_nombres')" class="mt-2" />
            </div>
            <div>
                <x-input-label for="representante_apellidos" value="Apellidos" />
                <x-text-input id="representante_apellidos" wire:model="representante_apellidos" autocomplete="family-name" class="mt-1 block w-full" />
                <x-input-error :messages="$errors->get('representante_apellidos')" class="mt-2" />
            </div>
            <div>
                <x-input-label for="email" value="Correo electrónico" />
                <x-text-input id="email" type="email" wire:model="email" autocomplete="email" class="mt-1 block w-full" />
                <x-input-error :messages="$errors->get('email')" class="mt-2" />
            </div>
            <div>
                <x-input-label for="telefono" value="Teléfono de contacto" />
                <x-text-input id="telefono" type="tel" wire:model="telefono" autocomplete="tel" class="mt-1 block w-full" />
                <x-input-error :messages="$errors->get('telefono')" class="mt-2" />
            </div>
        </fieldset>

        <fieldset class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <legend class="mb-3 font-medium text-gray-900">Contraseña</legend>
            <div>
                <x-input-label for="password" value="Crea una contraseña (mínimo 8 caracteres)" />
                <x-text-input id="password" type="password" wire:model="password" autocomplete="new-password" class="mt-1 block w-full" />
                <x-input-error :messages="$errors->get('password')" class="mt-2" />
            </div>
            <div>
                <x-input-label for="password_confirmation" value="Repite la contraseña" />
                <x-text-input id="password_confirmation" type="password" wire:model="password_confirmation" autocomplete="new-password" class="mt-1 block w-full" />
            </div>
        </fieldset>

        <x-captcha :pregunta="$pregunta" />

        <div class="flex justify-end">
            <x-primary-button>Registrarme</x-primary-button>
        </div>
    </form>
</div>
