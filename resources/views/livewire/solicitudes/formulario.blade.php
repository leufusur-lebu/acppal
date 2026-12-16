<?php

use App\Enums\EstadoSolicitud;
use App\Exceptions\TransicionNoPermitida;
use App\Models\Proveedor;
use App\Models\Solicitud;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

/**
 * Formulario del Anexo A: crea o corrige una solicitud (Borrador u Observada).
 */
new #[Layout('layouts.app')] class extends Component
{
    public ?Solicitud $solicitud = null;

    public string $embarcacion_id = '';
    public string $proveedor_id = '';
    public string $sitio = '';
    public string $posicion_abarloada = '1';
    public string $cantidad_litros = '';
    public string $tipo_combustible = 'Diésel';
    public string $fecha = '';
    public string $hora_inicio = '';
    public string $hora_termino = '';
    public string $faena_simultanea = '';
    public bool $vigilancia_especial = false;
    public string $vigilancia_motivo = '';
    public string $rancho_a_la_gira = '';
    public string $responsable_vigilancia = '';
    public bool $declaracion_seguridad = false;

    public function mount(?Solicitud $solicitud = null): void
    {
        $usuario = auth()->user();
        abort_unless($usuario->rol->esSolicitante(), 403);

        if ($solicitud?->exists) {
            abort_unless($solicitud->esEditablePor($usuario), 403);
            $this->solicitud = $solicitud;
            $this->fill([
                'embarcacion_id' => (string) $solicitud->embarcacion_id,
                'proveedor_id' => (string) $solicitud->proveedor_id,
                'sitio' => $solicitud->sitio,
                'posicion_abarloada' => (string) $solicitud->posicion_abarloada,
                'cantidad_litros' => (string) $solicitud->cantidad_litros,
                'tipo_combustible' => $solicitud->tipo_combustible,
                'fecha' => $solicitud->inicio_programado->format('Y-m-d'),
                'hora_inicio' => $solicitud->inicio_programado->format('H:i'),
                'hora_termino' => $solicitud->termino_programado->format('H:i'),
                'faena_simultanea' => (string) $solicitud->faena_simultanea,
                'vigilancia_especial' => $solicitud->vigilancia_especial,
                'vigilancia_motivo' => (string) $solicitud->vigilancia_motivo,
                'rancho_a_la_gira' => (string) $solicitud->rancho_a_la_gira,
                'responsable_vigilancia' => $solicitud->responsable_vigilancia,
                'declaracion_seguridad' => $solicitud->declaracion_seguridad_aceptada_at !== null,
            ]);
        } else {
            $this->solicitud = null;
            $this->embarcacion_id = (string) ($usuario->embarcacionesDisponibles()->value('id') ?? '');
        }
    }

    protected function rules(): array
    {
        return [
            'embarcacion_id' => ['required', Rule::in(auth()->user()->embarcacionesDisponibles()->pluck('id')->map(fn ($id) => (string) $id))],
            'proveedor_id' => ['required', 'exists:proveedores,id'],
            'sitio' => ['required', 'string', 'max:255'],
            'posicion_abarloada' => ['required', 'integer', 'between:1,'.Solicitud::POSICION_MAXIMA],
            'cantidad_litros' => ['required', 'integer', 'min:1'],
            'tipo_combustible' => ['required', Rule::in(Solicitud::TIPOS_COMBUSTIBLE)],
            'fecha' => ['required', 'date_format:Y-m-d'],
            'hora_inicio' => ['required', 'date_format:H:i'],
            'hora_termino' => ['required', 'date_format:H:i', 'after:hora_inicio'],
            'faena_simultanea' => ['nullable', 'string', 'max:1000'],
            'vigilancia_especial' => ['boolean'],
            'vigilancia_motivo' => ['nullable', 'required_if:vigilancia_especial,true', 'string', 'max:1000'],
            'rancho_a_la_gira' => ['nullable', 'string', 'max:1000'],
            'responsable_vigilancia' => ['required', 'string', 'max:255'],
            'declaracion_seguridad' => ['accepted'],
        ];
    }

    protected function messages(): array
    {
        return [
            'posicion_abarloada.between' => 'La faena solo se permite hasta la 3.ª embarcación abarloada.',
            'hora_termino.after' => 'El término debe ser posterior al inicio.',
            'vigilancia_motivo.required_if' => 'Indica el motivo de la vigilancia especial.',
            'declaracion_seguridad.accepted' => 'Debes aceptar la declaración de medidas de seguridad.',
        ];
    }

    public function guardar(bool $enviar = false): void
    {
        $this->validate();
        $usuario = auth()->user();

        $datos = [
            'embarcacion_id' => (int) $this->embarcacion_id,
            'proveedor_id' => (int) $this->proveedor_id,
            'sitio' => $this->sitio,
            'posicion_abarloada' => (int) $this->posicion_abarloada,
            'cantidad_litros' => (int) $this->cantidad_litros,
            'tipo_combustible' => $this->tipo_combustible,
            'inicio_programado' => Carbon::parse("{$this->fecha} {$this->hora_inicio}"),
            'termino_programado' => Carbon::parse("{$this->fecha} {$this->hora_termino}"),
            'faena_simultanea' => $this->faena_simultanea ?: null,
            'vigilancia_especial' => $this->vigilancia_especial,
            'vigilancia_motivo' => $this->vigilancia_especial ? $this->vigilancia_motivo : null,
            'rancho_a_la_gira' => $this->rancho_a_la_gira ?: null,
            'responsable_vigilancia' => $this->responsable_vigilancia,
            'declaracion_seguridad_aceptada_at' => $this->solicitud?->declaracion_seguridad_aceptada_at ?? now(),
        ];

        $solicitud = $this->solicitud ?? new Solicitud(['solicitante_id' => $usuario->id]);
        $solicitud->fill($datos);
        $solicitud->solicitante_id ??= $usuario->id;
        $solicitud->save();

        if ($enviar) {
            try {
                $solicitud->cambiarEstado(EstadoSolicitud::Enviada, $usuario);
            } catch (TransicionNoPermitida $e) {
                $this->addError('envio', $e->getMessage());
                $this->solicitud = $solicitud;

                return;
            }
        }

        session()->flash('estado', $enviar ? 'Solicitud enviada a la Capitanía.' : 'Borrador guardado.');
        $this->redirectRoute('solicitudes.ver', $solicitud, navigate: true);
    }

    public function with(): array
    {
        return [
            'embarcaciones' => auth()->user()->embarcacionesDisponibles()->orderBy('nombre')->get(),
            'proveedores' => Proveedor::query()->orderBy('razon_social')->get(),
            'tipos' => Solicitud::TIPOS_COMBUSTIBLE,
        ];
    }
}; ?>

<div>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ $solicitud ? "Corregir solicitud #{$solicitud->id}" : 'Nueva solicitud' }}
            <span class="block text-sm font-normal text-gray-500">Anexo A: autorización para faena de combustible</span>
        </h2>
    </x-slot>

    <div class="py-8">
        <form wire:submit="guardar(false)" class="max-w-3xl mx-auto sm:px-6 lg:px-8 space-y-6">
            @error('envio')
                <div class="rounded-md bg-red-50 p-4 text-sm text-red-700">{{ $message }}</div>
            @enderror

            <section class="bg-white shadow-sm sm:rounded-lg p-6 space-y-4">
                <h3 class="font-medium text-gray-900">Embarcación y proveedor</h3>

                @if ($embarcaciones->isEmpty())
                    <p class="text-sm text-red-600">No tienes embarcaciones asignadas. Pide a la Administración que te asigne una.</p>
                @endif

                <div>
                    <x-input-label for="embarcacion_id" value="Embarcación" />
                    <select id="embarcacion_id" wire:model="embarcacion_id" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm">
                        <option value="">Elige una embarcación</option>
                        @foreach ($embarcaciones as $embarcacion)
                            <option value="{{ $embarcacion->id }}">{{ $embarcacion->nombre }} · {{ $embarcacion->matricula }} · {{ $embarcacion->senal_llamada }}</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('embarcacion_id')" class="mt-2" />
                </div>

                <div>
                    <x-input-label for="proveedor_id" value="Empresa que efectuará la faena" />
                    <select id="proveedor_id" wire:model="proveedor_id" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm">
                        <option value="">Elige un proveedor</option>
                        @foreach ($proveedores as $proveedor)
                            <option value="{{ $proveedor->id }}">{{ $proveedor->razon_social }}</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('proveedor_id')" class="mt-2" />
                </div>
            </section>

            <section class="bg-white shadow-sm sm:rounded-lg p-6 space-y-4">
                <h3 class="font-medium text-gray-900">Faena</h3>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div class="sm:col-span-2">
                        <x-input-label for="sitio" value="Sitio o lugar de la faena" />
                        <x-text-input id="sitio" wire:model="sitio" class="mt-1 block w-full" />
                        <x-input-error :messages="$errors->get('sitio')" class="mt-2" />
                    </div>
                    <div>
                        <x-input-label for="posicion_abarloada" value="Posición abarloada" />
                        <select id="posicion_abarloada" wire:model="posicion_abarloada" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm">
                            <option value="1">1.ª</option>
                            <option value="2">2.ª</option>
                            <option value="3">3.ª</option>
                        </select>
                        <x-input-error :messages="$errors->get('posicion_abarloada')" class="mt-2" />
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <x-input-label for="cantidad_litros" value="Cantidad (litros)" />
                        <x-text-input id="cantidad_litros" type="number" min="1" wire:model="cantidad_litros" class="mt-1 block w-full" />
                        <x-input-error :messages="$errors->get('cantidad_litros')" class="mt-2" />
                    </div>
                    <div>
                        <x-input-label for="tipo_combustible" value="Tipo de combustible" />
                        <select id="tipo_combustible" wire:model="tipo_combustible" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm">
                            @foreach ($tipos as $tipo)
                                <option value="{{ $tipo }}">{{ $tipo }}</option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('tipo_combustible')" class="mt-2" />
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <x-input-label for="fecha" value="Fecha" />
                        <x-text-input id="fecha" type="date" wire:model="fecha" class="mt-1 block w-full" />
                        <x-input-error :messages="$errors->get('fecha')" class="mt-2" />
                    </div>
                    <div>
                        <x-input-label for="hora_inicio" value="Hora de inicio" />
                        <x-text-input id="hora_inicio" type="time" wire:model="hora_inicio" class="mt-1 block w-full" />
                        <x-input-error :messages="$errors->get('hora_inicio')" class="mt-2" />
                    </div>
                    <div>
                        <x-input-label for="hora_termino" value="Hora de término" />
                        <x-text-input id="hora_termino" type="time" wire:model="hora_termino" class="mt-1 block w-full" />
                        <x-input-error :messages="$errors->get('hora_termino')" class="mt-2" />
                    </div>
                </div>

                <div>
                    <x-input-label for="faena_simultanea" value="Faena simultánea con carga o descarga: tipo de carga y bodega (si aplica)" />
                    <textarea id="faena_simultanea" wire:model="faena_simultanea" rows="2" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm"></textarea>
                    <x-input-error :messages="$errors->get('faena_simultanea')" class="mt-2" />
                </div>

                <div>
                    <label class="inline-flex items-center gap-2">
                        <input type="checkbox" wire:model.live="vigilancia_especial" class="rounded border-gray-300">
                        <span class="text-sm text-gray-700">Se solicita vigilancia especial</span>
                    </label>
                    @if ($vigilancia_especial)
                        <textarea wire:model="vigilancia_motivo" rows="2" placeholder="Motivo" class="mt-2 block w-full border-gray-300 rounded-md shadow-sm"></textarea>
                        <x-input-error :messages="$errors->get('vigilancia_motivo')" class="mt-2" />
                    @endif
                </div>

                <div>
                    <x-input-label for="rancho_a_la_gira" value="Solicitud especial para rancho a la gira con otra nave, remolcador o lancha auxiliar (si aplica)" />
                    <textarea id="rancho_a_la_gira" wire:model="rancho_a_la_gira" rows="2" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm"></textarea>
                </div>
            </section>

            <section class="bg-white shadow-sm sm:rounded-lg p-6 space-y-4">
                <h3 class="font-medium text-gray-900">Seguridad</h3>

                <div>
                    <x-input-label for="responsable_vigilancia" value="Responsable de la vigilancia permanente de la operación" />
                    <x-text-input id="responsable_vigilancia" wire:model="responsable_vigilancia" class="mt-1 block w-full" />
                    <x-input-error :messages="$errors->get('responsable_vigilancia')" class="mt-2" />
                </div>

                <label class="flex items-start gap-2 rounded-md border border-gray-200 p-4">
                    <input type="checkbox" wire:model="declaracion_seguridad" class="mt-1 rounded border-gray-300">
                    <span class="text-sm text-gray-700">
                        El armador, capitán, agencia de nave y/o agencia de muellaje ha tomado todas las medidas de seguridad:
                        cercar el área, instalar letreros de advertencia (No fumar) en español e inglés, mantener operadores permanentes
                        durante la faena capaces de accionar válvulas de corte en caso de derrame, y tener el material sorbente mínimo
                        necesario para detener un principio de derrame. Se izará la bandera "B" de día y una luz roja de noche.
                    </span>
                </label>
                <x-input-error :messages="$errors->get('declaracion_seguridad')" class="mt-2" />
            </section>

            <div class="flex items-center justify-end gap-3">
                <x-secondary-button type="submit">Guardar borrador</x-secondary-button>
                <x-primary-button type="button" wire:click="guardar(true)">Enviar a Capitanía</x-primary-button>
            </div>
        </form>
    </div>
</div>
