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

    public function mount(Solicitud $solicitud): void
    {
        abort_unless($solicitud->esVisiblePara(auth()->user()), 403);
        $this->solicitud = $solicitud;
    }

    public function cambiarEstado(string $destino): void
    {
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

    public function registrarFinex(): void
    {
        try {
            $this->solicitud->registrarFinex(auth()->user(), $this->aviso_canal ?: null);
        } catch (TransicionNoPermitida $e) {
            $this->addError('accion', $e->getMessage());

            return;
        }

        session()->flash('estado', 'FINEX registrado.');
    }

    public function with(): array
    {
        $usuario = auth()->user();
        $this->solicitud->load(['embarcacion.armador', 'proveedor', 'solicitante', 'autorizadaPor', 'historial.usuario']);

        return [
            'usuario' => $usuario,
            'acciones' => $this->solicitud->accionesDisponiblesPara($usuario),
            'editable' => $this->solicitud->esEditablePor($usuario),
            'puedeFinex' => $usuario->rol->esSolicitante()
                && $this->solicitud->finex_at === null
                && in_array($this->solicitud->estado, [EstadoSolicitud::EnFaena, EstadoSolicitud::Terminada], true)
                && $this->solicitud->estaVinculadoA($usuario),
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

                <section class="bg-white shadow-sm sm:rounded-lg p-6">
                    <h3 class="font-medium text-gray-900 mb-4">Datos de la faena (Anexo A)</h3>
                    <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-3 text-sm">
                        <div><dt class="text-gray-500">Embarcación</dt><dd>{{ $solicitud->embarcacion->nombre }}</dd></div>
                        <div><dt class="text-gray-500">Señal de llamada · Matrícula</dt><dd>{{ $solicitud->embarcacion->senal_llamada }} · {{ $solicitud->embarcacion->matricula }}</dd></div>
                        <div><dt class="text-gray-500">Armador</dt><dd>{{ $solicitud->embarcacion->armador->name }}</dd></div>
                        <div><dt class="text-gray-500">Solicitante</dt><dd>{{ $solicitud->solicitante->name }}</dd></div>
                        <div><dt class="text-gray-500">Sitio</dt><dd>{{ $solicitud->sitio }} ({{ $solicitud->posicion_abarloada }}.ª abarloada)</dd></div>
                        <div><dt class="text-gray-500">Fecha y horario</dt><dd>{{ $solicitud->inicio_programado->format('d-m-Y H:i') }} a {{ $solicitud->termino_programado->format('H:i') }}</dd></div>
                        <div><dt class="text-gray-500">Cantidad y tipo</dt><dd>{{ number_format($solicitud->cantidad_litros, 0, ',', '.') }} L de {{ $solicitud->tipo_combustible }}</dd></div>
                        <div><dt class="text-gray-500">Proveedor</dt><dd>{{ $solicitud->proveedor->razon_social }} (SEC vence {{ $solicitud->proveedor->sec_vence?->format('d-m-Y') ?? 'sin dato' }})</dd></div>
                        <div><dt class="text-gray-500">Responsable de vigilancia</dt><dd>{{ $solicitud->responsable_vigilancia }}</dd></div>
                        <div><dt class="text-gray-500">Vigilancia especial</dt><dd>{{ $solicitud->vigilancia_especial ? 'Sí: '.$solicitud->vigilancia_motivo : 'No' }}</dd></div>
                        @if ($solicitud->faena_simultanea)
                            <div class="sm:col-span-2"><dt class="text-gray-500">Faena simultánea</dt><dd>{{ $solicitud->faena_simultanea }}</dd></div>
                        @endif
                        @if ($solicitud->rancho_a_la_gira)
                            <div class="sm:col-span-2"><dt class="text-gray-500">Rancho a la gira</dt><dd>{{ $solicitud->rancho_a_la_gira }}</dd></div>
                        @endif
                        <div class="sm:col-span-2"><dt class="text-gray-500">Declaración de seguridad</dt><dd>{{ $solicitud->declaracion_seguridad_aceptada_at ? 'Aceptada el '.$solicitud->declaracion_seguridad_aceptada_at->format('d-m-Y H:i') : 'Pendiente' }}</dd></div>
                    </dl>
                </section>

                @if ($solicitud->autorizada_at || $solicitud->comex_at)
                    <section class="bg-white shadow-sm sm:rounded-lg p-6">
                        <h3 class="font-medium text-gray-900 mb-4">Autorización y ejecución</h3>
                        <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-3 text-sm">
                            @if ($solicitud->autorizada_at)
                                <div><dt class="text-gray-500">Autorizada por</dt><dd>{{ $solicitud->autorizadaPor?->name }} el {{ $solicitud->autorizada_at->format('d-m-Y H:i') }}</dd></div>
                                <div><dt class="text-gray-500">Folio Capitanía</dt><dd>{{ $solicitud->folio_capitania ?? 'Sin folio' }}</dd></div>
                                @if ($solicitud->inspeccion_polmar)
                                    <div class="sm:col-span-2"><dt class="text-gray-500">Inspección POLMAR</dt><dd>{{ $solicitud->inspeccion_polmar }}</dd></div>
                                @endif
                            @endif
                            <div><dt class="text-gray-500">COMEX</dt><dd>{{ $solicitud->comex_at?->format('d-m-Y H:i') ?? 'Sin registrar' }}</dd></div>
                            <div><dt class="text-gray-500">FINEX</dt><dd>{{ $solicitud->finex_at?->format('d-m-Y H:i') ?? 'Sin registrar' }}</dd></div>
                            @if ($solicitud->terminada_at)
                                <div><dt class="text-gray-500">Terminada por el proveedor</dt><dd>{{ $solicitud->terminada_at->format('d-m-Y H:i') }}</dd></div>
                            @endif
                        </dl>
                    </section>
                @endif
            </div>

            <div class="space-y-6">
                @if ($editable || $acciones || $puedeFinex)
                    <section class="bg-white shadow-sm sm:rounded-lg p-6 space-y-4">
                        <h3 class="font-medium text-gray-900">Acciones</h3>

                        @error('accion')
                            <div class="rounded-md bg-red-50 p-3 text-sm text-red-700">{{ $message }}</div>
                        @enderror

                        @if ($editable)
                            <a href="{{ route('solicitudes.editar', $solicitud) }}" wire:navigate class="block text-center px-4 py-2 border border-gray-300 rounded-md text-sm text-gray-700 hover:bg-gray-50">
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

                <section class="bg-white shadow-sm sm:rounded-lg p-6">
                    <h3 class="font-medium text-gray-900 mb-4">Historial</h3>
                    <ol class="space-y-3 text-sm">
                        @forelse ($solicitud->historial as $registro)
                            <li wire:key="historial-{{ $registro->id }}">
                                <x-estado-badge :estado="$registro->estado_nuevo" :rol="$usuario->rol" />
                                <span class="text-gray-500">{{ $registro->created_at->format('d-m-Y H:i') }} · {{ $registro->usuario->name }}</span>
                                @if ($registro->motivo)
                                    <p class="mt-1 text-gray-700">{{ $registro->motivo }}</p>
                                @endif
                            </li>
                        @empty
                            <li class="text-gray-500">Creada el {{ $solicitud->created_at->format('d-m-Y H:i') }}. Aún sin cambios de estado.</li>
                        @endforelse
                    </ol>
                </section>
            </div>
        </div>
    </div>
</div>
