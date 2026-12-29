<?php

use App\Enums\EstadoVehiculo;
use App\Exceptions\VehiculoNoAprobable;
use App\Models\InscripcionSec;
use App\Models\Proveedor;
use App\Models\Vehiculo;
use App\Support\Rut;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

/**
 * Empresas abastecedoras y su inscripción SEC (resolución 12.600, A.2 y B.1),
 * y revisión de las inscripciones y los vehículos que ingresan los proveedores. Solo para la Administración.
 */
new #[Layout('layouts.app')] class extends Component
{
    public ?int $editandoId = null;

    public string $razon_social = '';
    public string $rut = '';
    public string $telefono = '';
    public string $sec_numero = '';
    public string $sec_vence = '';

    public bool $sec_sin_vencimiento = false;

    /** @var array<int, string> Motivo de rechazo escrito para cada inscripción SEC. */
    public array $motivosSec = [];

    /** @var array<int, string> Motivo de rechazo escrito para cada vehículo. */
    public array $motivos = [];

    public function mount(): void
    {
        $this->authorize('administrar');
    }

    public function nuevo(): void
    {
        $this->reset('editandoId', 'razon_social', 'rut', 'telefono', 'sec_numero', 'sec_vence', 'sec_sin_vencimiento');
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
        $this->sec_sin_vencimiento = $proveedor->sec_sin_vencimiento;
        $this->resetValidation();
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
            'sec_sin_vencimiento' => ['boolean'],
        ]);
        $datos['sec_vence'] = $datos['sec_sin_vencimiento'] ? null : ($datos['sec_vence'] ?: null);

        $proveedor = Proveedor::updateOrCreate(['id' => $this->editandoId], $datos);
        session()->flash('estado', "Proveedor {$proveedor->razon_social} guardado.");
        $this->nuevo();
    }

    public function aprobarInscripcion(int $id): void
    {
        $this->authorize('administrar');
        $this->resetValidation();
        $inscripcion = InscripcionSec::query()->enEstado(EstadoVehiculo::Pendiente)->findOrFail($id);

        if ($inscripcion->vence?->endOfDay()->isPast()) {
            $this->addError("inscripcion.{$id}", 'La inscripción está vencida.');

            return;
        }

        $inscripcion->aprobar(auth()->user());

        // Si esa empresa está abierta en el formulario, se recarga para no pisar la SEC recién aprobada
        if ($this->editandoId === $inscripcion->proveedor_id) {
            $this->editar($inscripcion->proveedor_id);
        }

        session()->flash('estado', "Inscripción SEC de {$inscripcion->proveedor->razon_social} aprobada.");
    }

    public function rechazarInscripcion(int $id): void
    {
        $this->authorize('administrar');
        $this->resetValidation();
        $inscripcion = InscripcionSec::query()->enEstado(EstadoVehiculo::Pendiente)->findOrFail($id);
        $motivo = trim($this->motivosSec[$id] ?? '');

        if ($motivo === '') {
            $this->addError("inscripcion.{$id}", 'Escribe el motivo del rechazo, para que el proveedor sepa qué corregir.');

            return;
        }

        $inscripcion->rechazar(auth()->user(), mb_substr($motivo, 0, 1000));
        unset($this->motivosSec[$id]);
        session()->flash('estado', "Inscripción SEC de {$inscripcion->proveedor->razon_social} rechazada.");
    }

    public function aprobarVehiculo(int $id): void
    {
        $this->authorize('administrar');
        $this->resetValidation();
        $vehiculo = Vehiculo::query()->enEstado(EstadoVehiculo::Pendiente)->findOrFail($id);

        try {
            $vehiculo->aprobar(auth()->user());
        } catch (VehiculoNoAprobable $e) {
            $this->addError("vehiculo.{$id}", $e->getMessage());

            return;
        }

        session()->flash('estado', "Vehículo {$vehiculo->patente} aprobado.");
    }

    public function rechazarVehiculo(int $id): void
    {
        $this->authorize('administrar');
        $this->resetValidation();
        $vehiculo = Vehiculo::query()->enEstado(EstadoVehiculo::Pendiente)->findOrFail($id);
        $motivo = trim($this->motivos[$id] ?? '');

        if ($motivo === '') {
            $this->addError("vehiculo.{$id}", 'Escribe el motivo del rechazo, para que el proveedor sepa qué corregir.');

            return;
        }

        $vehiculo->rechazar(auth()->user(), mb_substr($motivo, 0, 1000));
        unset($this->motivos[$id]);
        session()->flash('estado', "Vehículo {$vehiculo->patente} rechazado.");
    }

    public function with(): array
    {
        return [
            'proveedores' => Proveedor::query()->with(['vehiculos', 'usuarios'])->orderBy('razon_social')->get(),
            'inscripciones' => InscripcionSec::query()->enEstado(EstadoVehiculo::Pendiente)->with('proveedor')->oldest('id')->get(),
            'pendientes' => Vehiculo::query()->enEstado(EstadoVehiculo::Pendiente)->with(['proveedor', 'documentos'])->oldest('updated_at')->get(),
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

                @if ($inscripciones->isNotEmpty())
                    <section class="bg-white shadow-sm sm:rounded-lg p-6">
                        <h3 class="font-medium text-gray-900">Inscripciones SEC de empresas pendientes ({{ $inscripciones->count() }})</h3>
                        <ul class="mt-2 divide-y divide-gray-100">
                            @foreach ($inscripciones as $inscripcion)
                                <li wire:key="inscripcion-{{ $inscripcion->id }}" class="space-y-3 py-4">
                                    <p>{{ $inscripcion->proveedor->razon_social }} <span class="text-sm text-gray-500">RUT {{ $inscripcion->proveedor->rut }}</span></p>
                                    <p class="text-sm"><a href="{{ route('inscripciones.archivo', $inscripcion, false) }}" target="_blank" rel="noopener" class="text-indigo-600 hover:underline">Inscripción SEC N.° {{ $inscripcion->numero }}</a>
                                        <span class="text-gray-500">· {{ $inscripcion->vence ? 'vence '.$inscripcion->vence->format('d-m-Y') : 'sin fecha de vencimiento' }}</span></p>
                                    <div class="flex flex-wrap gap-2">
                                        <button type="button" wire:click="aprobarInscripcion({{ $inscripcion->id }})" class="px-3 py-2 rounded-md bg-gray-800 text-sm text-white hover:bg-gray-700">Aprobar</button>
                                        <x-text-input wire:model="motivosSec.{{ $inscripcion->id }}" placeholder="Motivo si rechazas" aria-label="Motivo de rechazo de la inscripción de {{ $inscripcion->proveedor->razon_social }}" class="flex-1 min-w-40 text-sm" />
                                        <button type="button" wire:click="rechazarInscripcion({{ $inscripcion->id }})" class="px-3 py-2 rounded-md border border-red-300 text-sm text-red-700 hover:bg-red-50">Rechazar</button>
                                    </div>
                                    <x-input-error :messages="$errors->get('inscripcion.'.$inscripcion->id)" />
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif

                @if ($pendientes->isNotEmpty())
                    <section class="bg-white shadow-sm sm:rounded-lg p-6">
                        <h3 class="font-medium text-gray-900">Vehículos pendientes de aprobación ({{ $pendientes->count() }})</h3>
                        <ul class="mt-2 divide-y divide-gray-100">
                            @foreach ($pendientes as $vehiculo)
                                <li wire:key="pendiente-{{ $vehiculo->id }}" class="space-y-3 py-4">
                                    <p><span class="font-mono font-semibold">{{ $vehiculo->patente }}</span> · {{ $vehiculo->proveedor->razon_social }} <span class="text-sm text-gray-500">RUT {{ $vehiculo->proveedor->rut }}</span></p>
                                    <x-vehiculo.documentos :vehiculo="$vehiculo" />
                                    <div class="flex flex-wrap gap-2">
                                        <button type="button" wire:click="aprobarVehiculo({{ $vehiculo->id }})" class="px-3 py-2 rounded-md bg-gray-800 text-sm text-white hover:bg-gray-700">Aprobar</button>
                                        <x-text-input wire:model="motivos.{{ $vehiculo->id }}" placeholder="Motivo si rechazas" aria-label="Motivo de rechazo de {{ $vehiculo->patente }}" class="flex-1 min-w-40 text-sm" />
                                        <button type="button" wire:click="rechazarVehiculo({{ $vehiculo->id }})" class="px-3 py-2 rounded-md border border-red-300 text-sm text-red-700 hover:bg-red-50">Rechazar</button>
                                    </div>
                                    <x-input-error :messages="$errors->get('vehiculo.'.$vehiculo->id)" />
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
                                <th class="px-4 py-3 font-medium">SEC de la empresa</th>
                                <th class="px-4 py-3 font-medium">Vehículos</th>
                                <th class="px-4 py-3"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($proveedores as $proveedor)
                                <tr wire:key="proveedor-{{ $proveedor->id }}">
                                    <td class="px-4 py-3">
                                        {{ $proveedor->razon_social }}
                                        @if ($proveedor->representante_rut)
                                            <p class="text-xs text-gray-500">{{ $proveedor->representante_nombres }} {{ $proveedor->representante_apellidos }}, RUT {{ $proveedor->representante_rut }}</p>
                                        @endif
                                        <p class="text-xs text-gray-500">{{ collect([$proveedor->telefono, ...$proveedor->usuarios->pluck('email')])->filter()->join(' · ') ?: 'Sin cuenta' }}</p>
                                    </td>
                                    <td class="px-4 py-3 whitespace-nowrap">{{ $proveedor->rut }}</td>
                                    <td class="px-4 py-3">
                                        {{ $proveedor->sec_numero ?? 'Sin número' }}
                                        @if ($proveedor->sec_sin_vencimiento)
                                            <span class="text-gray-500">· sin vencimiento</span>
                                        @elseif ($proveedor->sec_vence)
                                            <span @class(['text-red-600 font-medium' => ! $proveedor->secVigenteAl(now()), 'text-gray-500' => $proveedor->secVigenteAl(now())])>
                                                · vence {{ $proveedor->sec_vence->format('d-m-Y') }}
                                            </span>
                                        @else
                                            <span class="text-red-600">· sin vencimiento registrado</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3">
                                        @forelse ($proveedor->vehiculos as $vehiculo)
                                            <p class="whitespace-nowrap"><span class="font-mono">{{ $vehiculo->patente }}</span> <span class="text-xs text-gray-500">{{ $vehiculo->estado->etiqueta() }}</span></p>
                                        @empty
                                            <span class="text-gray-500">Ninguno</span>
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
                <p class="text-sm text-gray-500">La Capitanía no puede autorizar una faena si la inscripción SEC de la empresa no está vigente para esa fecha, o si la empresa no tiene ningún camión aprobado con sus documentos al día. Un camión con algo vencido no bloquea a los demás.</p>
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
                    <x-rut-input id="rut" wire:model="rut" placeholder="76.123.456-0" class="mt-1 block w-full" />
                    <x-input-error :messages="$errors->get('rut')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="telefono" value="Teléfono" />
                    <x-text-input id="telefono" wire:model="telefono" class="mt-1 block w-full" />
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <x-input-label for="sec_numero" value="N.° inscripción SEC" />
                        <x-text-input id="sec_numero" wire:model="sec_numero" class="mt-1 block w-full" />
                    </div>
                    <div>
                        <x-input-label for="sec_vence" value="Vence" />
                        <x-text-input id="sec_vence" type="date" wire:model="sec_vence" class="mt-1 block w-full" />
                        <x-input-error :messages="$errors->get('sec_vence')" class="mt-2" />
                    </div>
                </div>
                <label class="flex items-center gap-2 text-sm text-gray-600">
                    <input type="checkbox" wire:model="sec_sin_vencimiento" class="rounded border-gray-300">
                    La inscripción no indica vencimiento
                </label>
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
