<?php

use App\Enums\EstadoSolicitud;
use App\Exceptions\TransicionNoPermitida;
use App\Models\Solicitud;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    public Solicitud $solicitud;

    public string $motivo = '';
    public string $folio_capitania = '';
    public string $inspeccion_polmar = '';
    public string $aviso_canal = 'VHF 16';
    public string $vehiculo_id = '';

    public function mount(Solicitud $solicitud): void
    {
        abort_unless($solicitud->esVisiblePara(auth()->user()), 403);
        $this->solicitud = $solicitud;
        $this->vehiculo_id = (string) $solicitud->vehiculo_id;
    }

    public function elegirVehiculo(): void
    {
        $this->resetValidation();

        try {
            $this->solicitud->asignarVehiculo((int) $this->vehiculo_id, auth()->user());
        } catch (TransicionNoPermitida $e) {
            $this->addError('vehiculo_id', $this->vehiculo_id === '' ? 'Elige una patente.' : $e->getMessage());

            return;
        }

        session()->flash('estado', "Camión {$this->solicitud->vehiculo_patente} guardado para esta faena.");
    }

    public function cambiarEstado(string $destino): void
    {
        $this->resetValidation();
        $estado = EstadoSolicitud::from($destino);

        try {
            $this->solicitud->cambiarEstado($estado, auth()->user(), $this->motivo, [
                'folio_capitania' => $this->folio_capitania ?: null,
                'inspeccion_polmar' => $this->inspeccion_polmar ?: null,
                'aviso_canal' => $this->aviso_canal ?: null,
            ]);
        } catch (TransicionNoPermitida $e) {
            $this->addError('accion', $e->getMessage());

            return;
        }

        $this->reset('motivo');
        session()->flash('estado', "Solicitud {$estado->etiquetaPara(auth()->user()->rol)}.");
        $this->solicitud->refresh();
    }

    public function with(): array
    {
        $usuario = auth()->user();
        $this->solicitud->load(['embarcacion', 'proveedor', 'persona', 'autorizadaPor', 'historial.usuario', 'historial.persona']);

        return [
            'usuario' => $usuario,
            'acciones' => $this->solicitud->accionesDisponiblesPara($usuario),
            'editable' => false,
            'puedeFinex' => false,
            // Se avisa antes de que la Capitanía intente autorizar
            'impedimentos' => $usuario->rol->veTodo() && $this->solicitud->estado === EstadoSolicitud::Enviada
                ? $this->solicitud->proveedor->impedimentosAl($this->solicitud->termino_programado)
                : [],
            'puedeElegirVehiculo' => $puedeElegirVehiculo = $this->solicitud->puedeElegirVehiculo($usuario),
            'vehiculos' => $puedeElegirVehiculo ? $this->solicitud->vehiculosDisponibles()->get() : collect(),
            'mismoHorario' => $usuario->rol->veTodo() && ! $this->solicitud->estado->esFinal()
                ? $this->solicitud->faenasEnMismoHorario()
                : collect(),
        ];
    }
}; ?>

<div>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-4">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                Solicitud #{{ $solicitud->id }} · {{ $solicitud->embarcacion->nombre }}
            </h2>
            <x-estado-badge :estado="$solicitud->estado" :rol="$usuario->rol" class="text-sm" />
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-5xl mx-auto sm:px-6 lg:px-8 grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="lg:col-span-2 space-y-6">
                @if (session('estado'))
                    <div class="rounded-md bg-green-50 p-4 text-sm text-green-700">{{ session('estado') }}</div>
                @endif

                @if ($impedimentos)
                    <div class="rounded-md bg-red-50 p-4 text-sm text-red-700">
                        <p class="font-medium">No se puede autorizar por ahora:</p>
                        <ul class="mt-2 list-disc ps-5">
                            @foreach ($impedimentos as $impedimento)
                                <li>{{ $impedimento }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @if ($mismoHorario->isNotEmpty())
                    <div class="rounded-md bg-yellow-50 p-4 text-sm text-yellow-800">
                        <p class="font-medium">Hay {{ $mismoHorario->count() }} faena(s) autorizada(s) en el mismo horario:</p>
                        <ul class="mt-2 list-disc ps-5">
                            @foreach ($mismoHorario as $otra)
                                <li>
                                    <a href="{{ route('solicitudes.ver', $otra) }}" wire:navigate class="underline">#{{ $otra->id }}</a>
                                    {{ $otra->embarcacion->nombre }}, {{ $otra->sitio }} ({{ $otra->posicion_abarloada }}.ª),
                                    {{ $otra->inicio_programado->format('H:i') }} a {{ $otra->termino_programado->format('H:i') }}
                                </li>
                            @endforeach
                        </ul>
                        <p class="mt-2">Recuerda: no más de una faena simultánea en el mismo abarloamiento y un área de resguardo de dos embarcaciones por lado.</p>
                    </div>
                @endif

                <x-solicitud.detalle :solicitud="$solicitud" />
            </div>

            <div class="space-y-6">
                @if ($puedeElegirVehiculo)
                    <form wire:submit="elegirVehiculo" class="bg-white shadow-sm sm:rounded-lg p-6 space-y-3">
                        <h3 class="font-medium text-gray-900">Camión que enviarás</h3>
                        @if ($vehiculos->isEmpty())
                            <p class="text-sm text-red-700">No tienes camiones aprobados con sus documentos al día para esa fecha.
                                Revísalos en <a href="{{ route('vehiculos.index') }}" class="underline">Mis vehículos</a>.</p>
                        @else
                            <select wire:model="vehiculo_id" aria-label="Camión que enviarás" class="block w-full border-gray-300 rounded-md shadow-sm text-sm">
                                <option value="">Elige una patente</option>
                                @foreach ($vehiculos as $vehiculo)
                                    <option value="{{ $vehiculo->id }}">{{ $vehiculo->patente }}</option>
                                @endforeach
                            </select>
                            <p class="text-xs text-gray-500">Solo aparecen los que tienen sus documentos al día. Puedes cambiarlo hasta que comience la faena.</p>
                            <x-primary-button>Guardar camión</x-primary-button>
                        @endif
                        <x-input-error :messages="$errors->get('vehiculo_id')" />
                    </form>
                @endif

                @if ($editable || $acciones || $puedeFinex)
                    <section class="bg-white shadow-sm sm:rounded-lg p-6 space-y-4">
                        <h3 class="font-medium text-gray-900">Acciones</h3>

                        @error('accion')
                            <div class="rounded-md bg-red-50 p-3 text-sm text-red-700">{{ $message }}</div>
                        @enderror

                        @if ($editable)
                            <a href="{{ route('portal.corregir', $solicitud) }}" wire:navigate class="block text-center px-4 py-2 border border-gray-300 rounded-md text-sm text-gray-700 hover:bg-gray-50">
                                Editar datos
                            </a>
                        @endif

                        @if (in_array(\App\Enums\EstadoSolicitud::Autorizada, $acciones, true))
                            <div class="space-y-2">
                                <x-text-input wire:model="folio_capitania" placeholder="Folio de la autorización (opcional)" class="block w-full text-sm" />
                                <textarea wire:model="inspeccion_polmar" rows="2" placeholder="Inspección POLMAR en terreno (opcional)" class="block w-full border-gray-300 rounded-md shadow-sm text-sm"></textarea>
                            </div>
                        @endif

                        @if (in_array(\App\Enums\EstadoSolicitud::EnFaena, $acciones, true) || $puedeFinex)
                            <div>
                                <x-input-label for="aviso_canal" value="Aviso por" />
                                <select id="aviso_canal" wire:model="aviso_canal" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm text-sm">
                                    <option>VHF 16</option>
                                    <option>Teléfono</option>
                                </select>
                            </div>
                        @endif

                        @if (collect($acciones)->contains(fn ($accion) => \App\Enums\EstadoSolicitud::exigeMotivo($accion)))
                            <textarea wire:model="motivo" rows="2" placeholder="Motivo (obligatorio para observar, rechazar, suspender o cancelar)" class="block w-full border-gray-300 rounded-md shadow-sm text-sm"></textarea>
                        @endif

                        <div class="flex flex-col gap-2">
                            @foreach ($acciones as $accion)
                                <button type="button" wire:click="cambiarEstado('{{ $accion->value }}')" wire:key="accion-{{ $accion->value }}"
                                    @class([
                                        'px-4 py-2 rounded-md text-sm font-medium',
                                        'bg-gray-800 text-white hover:bg-gray-700' => ! \App\Enums\EstadoSolicitud::exigeMotivo($accion),
                                        'border border-red-300 text-red-700 hover:bg-red-50' => \App\Enums\EstadoSolicitud::exigeMotivo($accion),
                                    ])>
                                    {{ $accion->accion() }}
                                </button>
                            @endforeach

                            @if ($puedeFinex)
                                <button type="button" wire:click="registrarFinex" class="px-4 py-2 rounded-md text-sm font-medium bg-gray-800 text-white hover:bg-gray-700">
                                    Registrar término (FINEX)
                                </button>
                            @endif
                        </div>
                    </section>
                @endif

                <x-solicitud.historial :solicitud="$solicitud" :rol="$usuario->rol" />
            </div>
        </div>
    </div>
</div>
