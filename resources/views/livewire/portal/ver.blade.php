<?php

use App\Enums\EstadoSolicitud;
use App\Exceptions\TransicionNoPermitida;
use App\Models\Persona;
use App\Models\Solicitud;
use App\Support\Portal;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.portal')] class extends Component
{
    public Solicitud $solicitud;

    public string $motivo = '';
    public string $folio_capitania = '';
    public string $inspeccion_polmar = '';
    public string $aviso_canal = 'VHF 16';

    public function mount(Solicitud $solicitud): void
    {
        $persona = Portal::persona();

        if ($persona === null) {
            $this->redirectRoute('portal.ingresar', navigate: true);

            return;
        }

        abort_unless($solicitud->esVisiblePara($persona), 403);
        $this->solicitud = $solicitud;
    }

    private function persona(): Persona
    {
        return Portal::persona() ?? abort(403);
    }

    public function cambiarEstado(string $destino): void
    {
        $this->resetValidation();
        $estado = EstadoSolicitud::from($destino);

        try {
            $this->solicitud->cambiarEstado($estado, $this->persona(), $this->motivo, [
                'folio_capitania' => $this->folio_capitania ?: null,
                'inspeccion_polmar' => $this->inspeccion_polmar ?: null,
                'aviso_canal' => $this->aviso_canal ?: null,
            ]);
        } catch (TransicionNoPermitida $e) {
            $this->addError('accion', $e->getMessage());

            return;
        }

        $this->reset('motivo');
        session()->flash('estado', "Solicitud {$estado->etiqueta()}.");
        $this->solicitud->refresh();
    }

    public function registrarFinex(): void
    {
        try {
            $this->solicitud->registrarFinex($this->persona(), $this->aviso_canal ?: null);
        } catch (TransicionNoPermitida $e) {
            $this->addError('accion', $e->getMessage());

            return;
        }

        session()->flash('estado', 'FINEX registrado.');
    }

    public function with(): array
    {
        $persona = $this->persona();
        $this->solicitud->load(['embarcacion', 'proveedor', 'persona', 'autorizadaPor', 'historial.usuario', 'historial.persona']);

        return [
            'rol' => $this->solicitud->rolDe($persona),
            'acciones' => $this->solicitud->accionesDisponiblesPara($persona),
            'editable' => $this->solicitud->esEditablePor($persona),
            'puedeFinex' => $this->solicitud->finex_at === null
                && in_array($this->solicitud->estado, [EstadoSolicitud::EnFaena, EstadoSolicitud::Terminada], true),
            'mismoHorario' => collect(),
        ];
    }
}; ?>

<div>
    <div class="mb-6 flex items-center justify-between gap-4">
        <div>
            <a href="{{ route('portal.solicitudes') }}" wire:navigate class="text-sm text-indigo-600 hover:underline">Mis solicitudes</a>
            <h1 class="text-2xl font-semibold">Solicitud #{{ $solicitud->id }} · {{ $solicitud->embarcacion->nombre }}</h1>
        </div>
        <x-estado-badge :estado="$solicitud->estado" :rol="$rol" class="text-sm" />
    </div>

    <div>
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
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

                <x-solicitud.detalle :solicitud="$solicitud" />
            </div>

            <div class="space-y-6">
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

                <x-solicitud.historial :solicitud="$solicitud" :rol="$rol" />
            </div>
        </div>
    </div>
</div>
