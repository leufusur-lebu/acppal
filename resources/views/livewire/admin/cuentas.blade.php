<?php

use App\Enums\Rol;
use App\Models\Proveedor;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

/**
 * Cuentas de Capitanía y Administración. Los proveedores ingresan con RUT y patente (ver admin.proveedores);
 * sus cuentas antiguas se pueden editar, pero no se crean nuevas. Solo para la Administración del puerto.
 */
new #[Layout('layouts.app')] class extends Component
{
    public ?int $editandoId = null;

    public string $name = '';
    public string $email = '';
    public string $rol = '';
    public string $proveedor_id = '';

    /** Contraseña temporal recién generada, para entregarla a la persona. */
    public ?string $claveTemporal = null;
    public ?string $claveDe = null;

    public function mount(): void
    {
        $this->authorize('administrar');
    }

    public function nueva(): void
    {
        $this->reset('editandoId', 'name', 'email', 'rol', 'proveedor_id');
        $this->resetValidation();
    }

    public function editar(int $id): void
    {
        $usuario = User::findOrFail($id);
        $this->editandoId = $usuario->id;
        $this->name = $usuario->name;
        $this->email = $usuario->email;
        $this->rol = $usuario->rol->value;
        $this->proveedor_id = (string) ($usuario->proveedor_id ?? '');
        $this->resetValidation();
    }

    /** @return list<Rol> */
    private function rolesPermitidos(): array
    {
        $esProveedor = $this->editandoId && User::find($this->editandoId)?->rol === Rol::Proveedor;

        return $esProveedor ? [...Rol::conCuenta(), Rol::Proveedor] : Rol::conCuenta();
    }

    public function guardar(): void
    {
        $this->authorize('administrar');

        $datos = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->editandoId)],
            'rol' => ['required', Rule::in(array_map(fn (Rol $rol) => $rol->value, $this->rolesPermitidos()))],
            'proveedor_id' => ['nullable', 'required_if:rol,proveedor', 'exists:proveedores,id'],
        ], ['proveedor_id.required_if' => 'Elige la empresa del proveedor.']);

        $datos['proveedor_id'] = $datos['rol'] === Rol::Proveedor->value ? (int) $datos['proveedor_id'] : null;

        if ($this->editandoId) {
            $usuario = User::findOrFail($this->editandoId);

            if ($usuario->is(auth()->user()) && $datos['rol'] !== Rol::Administracion->value) {
                $this->addError('rol', 'No puedes quitarte el rol de Administración a ti mismo.');

                return;
            }

            $usuario->update($datos);
            session()->flash('estado', "Cuenta de {$usuario->name} actualizada.");
        } else {
            $clave = Str::password(12, symbols: false);
            $usuario = User::create([...$datos, 'password' => $clave, 'email_verified_at' => now()]);
            $this->claveTemporal = $clave;
            $this->claveDe = $usuario->email;
            session()->flash('estado', "Cuenta de {$usuario->name} creada.");
        }

        $this->nueva();
    }

    public function restablecerClave(int $id): void
    {
        $this->authorize('administrar');
        $usuario = User::findOrFail($id);
        $clave = Str::password(12, symbols: false);
        $usuario->update(['password' => $clave]);
        $this->claveTemporal = $clave;
        $this->claveDe = $usuario->email;
    }

    public function with(): array
    {
        return [
            'usuarios' => User::query()->with('proveedor')->orderBy('rol')->orderBy('name')->get(),
            'roles' => $this->rolesPermitidos(),
            'proveedores' => Proveedor::query()->orderBy('razon_social')->get(),
        ];
    }
}; ?>

<div>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Cuentas</h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-6xl mx-auto sm:px-6 lg:px-8 grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="lg:col-span-2 space-y-4">
                @if (session('estado'))
                    <div class="rounded-md bg-green-50 p-4 text-sm text-green-700">{{ session('estado') }}</div>
                @endif

                @if ($claveTemporal)
                    <div class="rounded-md bg-yellow-50 p-4 text-sm text-yellow-800">
                        Contraseña temporal de <strong>{{ $claveDe }}</strong>: <code class="font-mono text-base">{{ $claveTemporal }}</code><br>
                        Entrégala a la persona; no se volverá a mostrar. Puede cambiarla en su perfil.
                    </div>
                @endif

                <div class="bg-white shadow-sm sm:rounded-lg overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-left text-gray-600">
                            <tr>
                                <th class="px-4 py-3 font-medium">Nombre</th>
                                <th class="px-4 py-3 font-medium">Correo</th>
                                <th class="px-4 py-3 font-medium">Rol</th>
                                <th class="px-4 py-3"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($usuarios as $usuario)
                                <tr wire:key="usuario-{{ $usuario->id }}">
                                    <td class="px-4 py-3">{{ $usuario->name }}</td>
                                    <td class="px-4 py-3">{{ $usuario->email }}</td>
                                    <td class="px-4 py-3">{{ $usuario->rol->etiqueta() }}@if ($usuario->proveedor) <span class="text-gray-500">· {{ $usuario->proveedor->razon_social }}</span>@endif</td>
                                    <td class="px-4 py-3 text-right whitespace-nowrap space-x-3">
                                        <button type="button" wire:click="editar({{ $usuario->id }})" class="text-indigo-600 hover:underline">Editar</button>
                                        <button type="button" wire:click="restablecerClave({{ $usuario->id }})" wire:confirm="¿Generar una nueva contraseña para {{ $usuario->name }}?" class="text-gray-600 hover:underline">Nueva contraseña</button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <form wire:submit="guardar" class="bg-white shadow-sm sm:rounded-lg p-6 space-y-4 self-start">
                <h3 class="font-medium text-gray-900">{{ $editandoId ? 'Editar cuenta' : 'Nueva cuenta' }}</h3>

                <div>
                    <x-input-label for="name" value="Nombre" />
                    <x-text-input id="name" wire:model="name" class="mt-1 block w-full" />
                    <x-input-error :messages="$errors->get('name')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="email" value="Correo" />
                    <x-text-input id="email" type="email" wire:model="email" class="mt-1 block w-full" />
                    <x-input-error :messages="$errors->get('email')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="rol" value="Rol" />
                    <select id="rol" wire:model.live="rol" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm">
                        <option value="">Elige un rol</option>
                        @foreach ($roles as $opcion)
                            <option value="{{ $opcion->value }}">{{ $opcion->etiqueta() }}</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('rol')" class="mt-2" />
                </div>
                @if ($rol === 'proveedor')
                    <div>
                        <x-input-label for="proveedor_id" value="Empresa" />
                        <select id="proveedor_id" wire:model="proveedor_id" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm">
                            <option value="">Elige la empresa</option>
                            @foreach ($proveedores as $proveedor)
                                <option value="{{ $proveedor->id }}">{{ $proveedor->razon_social }}</option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('proveedor_id')" class="mt-2" />
                        @if ($proveedores->isEmpty())
                            <p class="mt-1 text-sm text-gray-500">Primero registra la empresa en <a href="{{ route('admin.proveedores') }}" wire:navigate class="underline">Proveedores</a>.</p>
                        @endif
                    </div>
                @endif

                <p class="text-xs text-gray-500">Al crear la cuenta se genera una contraseña temporal para entregar a la persona. Los proveedores no necesitan cuenta: aprueba sus patentes en <a href="{{ route('admin.proveedores') }}" wire:navigate class="underline">Proveedores</a>.</p>

                <div class="flex justify-end gap-3">
                    @if ($editandoId)
                        <x-secondary-button type="button" wire:click="nueva">Cancelar</x-secondary-button>
                    @endif
                    <x-primary-button>{{ $editandoId ? 'Guardar' : 'Crear cuenta' }}</x-primary-button>
                </div>
            </form>
        </div>
    </div>
</div>
