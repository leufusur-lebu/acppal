<?php

use App\Exceptions\PatenteNoDisponible;
use App\Models\Proveedor;
use App\Models\Vehiculo;
use App\Support\Rut;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

/**
 * Empresas abastecedoras, su autorización SEC (resolución 12.600, A.2 y B.1) y sus patentes:
 * aprueba las que piden los proveedores. Solo para la Administración.
 */
new #[Layout('layouts.app')] class extends Component
{
    public ?int $editandoId = null;

    public string $razon_social = '';
    public string $rut = '';
    public string $telefono = '';
    public string $sec_numero = '';
    public string $sec_vence = '';

    /** @var list<string> Patentes aprobadas del proveedor en edición; se guardan junto con el formulario. */
    public array $patentes = [];
    public string $patente = '';

    public function mount(): void
    {
        $this->authorize('administrar');
    }

    public function nuevo(): void
    {
        $this->reset();
        $this->resetValidation();
    }

    public function editar(int $id): void
    {
        $proveedor = Proveedor::findOrFail($id);
        $this->editandoId = $proveedor->id;
        $this->razon_social = $proveedor->razon_social;
        $this->rut = $proveedor->rut;
        $this->telefono = (string) $proveedor->telefono;
        $this->sec_numero = (string) $proveedor->sec_numero;
        $this->sec_vence = (string) $proveedor->sec_vence?->format('Y-m-d');
        $this->patentes = $proveedor->vehiculos()->aprobados()->pluck('patente')->all();
        $this->patente = '';
        $this->resetValidation();
    }

    public function agregarPatente(): bool
    {
        $this->resetValidation('patente');
        $patente = Vehiculo::normalizarPatente($this->patente);

        if ($patente === null) {
            $this->addError('patente', Vehiculo::MENSAJE_FORMATO);

            return false;
        }

        if (! $this->patenteDisponible($patente)) {
            return false;
        }

        $this->patentes = array_values(array_unique([...$this->patentes, $patente]));
        $this->patente = '';

        return true;
    }

    public function aprobarPatente(int $id): void
    {
        $this->authorize('administrar');
        $vehiculo = Vehiculo::query()->pendientes()->with('proveedor')->findOrFail($id);

        try {
            $vehiculo->aprobar(auth()->user());
        } catch (PatenteNoDisponible $e) {
            $this->addError('pendientes', $e->getMessage());

            return;
        }

        // Si se está editando esa empresa, que el guardado no quite la patente recién aprobada
        if ($this->editandoId === $vehiculo->proveedor_id) {
            $this->patentes = array_values(array_unique([...$this->patentes, $vehiculo->patente]));
        }

        session()->flash('estado', "Patente {$vehiculo->patente} aprobada para {$vehiculo->proveedor->razon_social}.");
    }

    public function rechazarPatente(int $id): void
    {
        $this->authorize('administrar');
        $vehiculo = Vehiculo::query()->pendientes()->findOrFail($id);
        $vehiculo->delete();
        session()->flash('estado', "Patente {$vehiculo->patente} rechazada.");
    }

    public function quitarPatente(string $patente): void
    {
        $this->patentes = array_values(array_diff($this->patentes, [$patente]));
    }

    /** Una patente aprobada pertenece a un solo proveedor. */
    private function patenteDisponible(string $patente): bool
    {
        $otro = Vehiculo::query()->aprobados()->with('proveedor')->where('patente', $patente)
            ->where('proveedor_id', '!=', $this->editandoId ?? 0)->first();

        if ($otro) {
            $this->addError('patente', "La patente {$patente} ya está aprobada para {$otro->proveedor->razon_social}.");
        }

        return $otro === null;
    }

    public function guardar(): void
    {
        $this->authorize('administrar');
        $this->rut = Rut::normalizar($this->rut) ?? $this->rut;

        $datos = $this->validate([
            'razon_social' => ['required', 'string', 'max:255'],
            'rut' => ['required', new \App\Rules\RutValido, Rule::unique('proveedores', 'rut')->ignore($this->editandoId)],
            'telefono' => ['nullable', 'string', 'max:30'],
            'sec_numero' => ['nullable', 'string', 'max:50'],
            'sec_vence' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $datos['sec_vence'] = $datos['sec_vence'] ?: null;

        // Si quedó una patente escrita sin presionar "Agregar", se incluye igual
        if (trim($this->patente) !== '' && ! $this->agregarPatente()) {
            return;
        }

        foreach ($this->patentes as $patente) {
            if (! $this->patenteDisponible($patente)) {
                return;
            }
        }

        $proveedor = DB::transaction(function () use ($datos) {
            $proveedor = Proveedor::updateOrCreate(['id' => $this->editandoId], $datos);
            $proveedor->vehiculos()->aprobados()->whereNotIn('patente', $this->patentes)->delete();

            foreach ($this->patentes as $patente) {
                $proveedor->vehiculos()->firstOrCreate(['patente' => $patente])->aprobar(auth()->user());
            }

            return $proveedor;
        });

        session()->flash('estado', "Proveedor {$proveedor->razon_social} guardado.");
        $this->nuevo();
    }

    public function with(): array
    {
        return [
            'proveedores' => Proveedor::query()
                ->with(['vehiculos' => fn ($q) => $q->aprobados()])
                ->orderBy('razon_social')->get(),
            'pendientes' => Vehiculo::query()->pendientes()->with('proveedor')->oldest('id')->get(),
        ];
    }
}; ?>

<div>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Proveedores de combustible</h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-6xl mx-auto sm:px-6 lg:px-8 grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="lg:col-span-2 space-y-4">
                @if (session('estado'))
                    <div class="rounded-md bg-green-50 p-4 text-sm text-green-700">{{ session('estado') }}</div>
                @endif

                @if ($pendientes->isNotEmpty() || $errors->has('pendientes'))
                    <section class="bg-white shadow-sm sm:rounded-lg p-6">
                        <h3 class="font-medium text-gray-900">Patentes pendientes de aprobación ({{ $pendientes->count() }})</h3>
                        <x-input-error :messages="$errors->get('pendientes')" class="mt-2" />
                        <ul class="mt-2 divide-y divide-gray-100 text-sm">
                            @foreach ($pendientes as $vehiculo)
                                <li wire:key="pendiente-{{ $vehiculo->id }}" class="flex flex-wrap items-center justify-between gap-3 py-3">
                                    <div>
                                        <span class="font-mono font-semibold">{{ $vehiculo->patente }}</span> · {{ $vehiculo->proveedor->razon_social }}
                                        <p class="text-gray-500">{{ $vehiculo->contacto }} · {{ $vehiculo->created_at->format('d-m-Y H:i') }}</p>
                                    </div>
                                    <div class="flex gap-3">
                                        <button type="button" wire:click="aprobarPatente({{ $vehiculo->id }})" class="px-3 py-1.5 rounded-md bg-gray-800 text-white hover:bg-gray-700">Aprobar</button>
                                        <button type="button" wire:click="rechazarPatente({{ $vehiculo->id }})" wire:confirm="¿Rechazar la patente {{ $vehiculo->patente }}?" class="px-3 py-1.5 rounded-md border border-red-300 text-red-700 hover:bg-red-50">Rechazar</button>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif

                <div class="bg-white shadow-sm sm:rounded-lg overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-left text-gray-600">
                            <tr>
                                <th class="px-4 py-3 font-medium">Razón social</th>
                                <th class="px-4 py-3 font-medium">RUT</th>
                                <th class="px-4 py-3 font-medium">Autorización SEC</th>
                                <th class="px-4 py-3 font-medium">Vehículos</th>
                                <th class="px-4 py-3"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($proveedores as $proveedor)
                                <tr wire:key="proveedor-{{ $proveedor->id }}">
                                    <td class="px-4 py-3">{{ $proveedor->razon_social }}</td>
                                    <td class="px-4 py-3">{{ $proveedor->rut }}</td>
                                    <td class="px-4 py-3">
                                        {{ $proveedor->sec_numero ?? 'Sin número' }}
                                        @if ($proveedor->sec_vence)
                                            <span @class(['text-red-600 font-medium' => ! $proveedor->secVigenteAl(now()), 'text-gray-500' => $proveedor->secVigenteAl(now())])>
                                                · vence {{ $proveedor->sec_vence->format('d-m-Y') }}
                                            </span>
                                        @else
                                            <span class="text-red-600">· sin vencimiento registrado</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3">
                                        @forelse ($proveedor->vehiculos as $vehiculo)
                                            <span class="inline-block rounded bg-gray-100 px-2 py-0.5 font-mono text-xs">{{ $vehiculo->patente }}</span>
                                        @empty
                                            <span class="text-red-600">Sin patentes aprobadas</span>
                                        @endforelse
                                    </td>
                                    <td class="px-4 py-3 text-right"><button type="button" wire:click="editar({{ $proveedor->id }})" class="text-indigo-600 hover:underline">Editar</button></td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="px-4 py-8 text-center text-gray-500">No hay proveedores registrados.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <p class="text-sm text-gray-500">La Capitanía no puede autorizar una faena si la autorización SEC del proveedor vence antes de la fecha de la faena.</p>
                <p class="text-sm text-gray-500">Los proveedores ingresan en <a href="{{ route('proveedor.ingresar') }}" class="underline">Ingreso proveedores</a> con el RUT de la empresa y la patente de un vehículo. Las patentes nuevas quedan pendientes hasta que las apruebes aquí.</p>
            </div>

            <form wire:submit="guardar" class="bg-white shadow-sm sm:rounded-lg p-6 space-y-4 self-start">
                <h3 class="font-medium text-gray-900">{{ $editandoId ? 'Editar proveedor' : 'Nuevo proveedor' }}</h3>
                <div>
                    <x-input-label for="razon_social" value="Razón social" />
                    <x-text-input id="razon_social" wire:model="razon_social" class="mt-1 block w-full" />
                    <x-input-error :messages="$errors->get('razon_social')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="rut" value="RUT" />
                    <x-text-input id="rut" wire:model="rut" placeholder="76.123.456-0" class="mt-1 block w-full" />
                    <x-input-error :messages="$errors->get('rut')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="telefono" value="Teléfono" />
                    <x-text-input id="telefono" wire:model="telefono" class="mt-1 block w-full" />
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <x-input-label for="sec_numero" value="N.° autorización SEC" />
                        <x-text-input id="sec_numero" wire:model="sec_numero" class="mt-1 block w-full" />
                    </div>
                    <div>
                        <x-input-label for="sec_vence" value="Vence" />
                        <x-text-input id="sec_vence" type="date" wire:model="sec_vence" class="mt-1 block w-full" />
                        <x-input-error :messages="$errors->get('sec_vence')" class="mt-2" />
                    </div>
                </div>
                <div>
                    <x-input-label for="patente" value="Patentes aprobadas" />
                    @if ($patentes)
                        <ul class="mt-2 flex flex-wrap gap-2">
                            @foreach ($patentes as $enrolada)
                                <li wire:key="patente-{{ $enrolada }}" class="inline-flex items-center gap-2 rounded bg-gray-100 px-2 py-1 text-sm">
                                    <span class="font-mono">{{ $enrolada }}</span>
                                    <button type="button" wire:click="quitarPatente('{{ $enrolada }}')" class="text-red-600 hover:underline" aria-label="Quitar patente {{ $enrolada }}">Quitar</button>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    <div class="mt-2 flex gap-2">
                        <x-text-input id="patente" wire:model="patente" wire:keydown.enter.prevent="agregarPatente" placeholder="BBCL23" class="block w-full min-w-0 uppercase placeholder:normal-case" />
                        <x-secondary-button type="button" wire:click="agregarPatente">Agregar</x-secondary-button>
                    </div>
                    <x-input-error :messages="$errors->get('patente')" class="mt-2" />
                    <p class="mt-1 text-xs text-gray-500">Las que agregues aquí quedan aprobadas al guardar.</p>
                </div>
                <div class="flex justify-end gap-3">
                    @if ($editandoId)
                        <x-secondary-button type="button" wire:click="nuevo">Cancelar</x-secondary-button>
                    @endif
                    <x-primary-button>Guardar</x-primary-button>
                </div>
            </form>
        </div>
    </div>
</div>
