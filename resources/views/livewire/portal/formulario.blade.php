<?php

use App\Enums\EstadoSolicitud;
use App\Exceptions\TransicionNoPermitida;
use App\Models\Embarcacion;
use App\Models\Proveedor;
use App\Models\Solicitud;
use App\Support\Portal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

/**
 * Formulario del Anexo A en el portal público. Crea y envía la solicitud, o corrige una observada.
 */
new #[Layout('layouts.portal')] class extends Component
{
    public ?Solicitud $solicitud = null;

    public int $embarcacionId;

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
        $persona = Portal::persona();

        if ($persona === null) {
            $this->redirectRoute('portal.ingresar', navigate: true);

            return;
        }

        if ($solicitud?->exists) {
            abort_unless($solicitud->esEditablePor($persona), 403);
            $this->solicitud = $solicitud;
            $this->embarcacionId = $solicitud->embarcacion_id;
            $this->fill([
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
            ]);

            return;
        }

        $embarcacion = Portal::embarcacion($persona);

        if ($embarcacion === null) {
            $this->redirectRoute('portal.ingresar', navigate: true);

            return;
        }

        $this->solicitud = null;
        $this->embarcacionId = $embarcacion->id;
    }

    protected function rules(): array
    {
        return [
            'proveedor_id' => ['required', Rule::in(Proveedor::query()->elegibles()->pluck('id'))],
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

    public function enviar(): void
    {
        $this->validate();
        $persona = Portal::persona();
        abort_if($persona === null, 403);

        $calidad = $persona->calidadEn($this->embarcacionId);
        abort_if($calidad === null, 403);

        $datos = [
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
            'declaracion_seguridad_aceptada_at' => now(),
        ];

        $solicitud = $this->solicitud ?? new Solicitud([
            'embarcacion_id' => $this->embarcacionId,
            'persona_id' => $persona->id,
            'calidad_solicitante' => $calidad,
        ]);

        try {
            DB::transaction(function () use ($solicitud, $datos, $persona) {
                $solicitud->fill($datos)->save();
                $solicitud->cambiarEstado(EstadoSolicitud::Enviada, $persona);
            });
        } catch (TransicionNoPermitida $e) {
            $this->addError('envio', $e->getMessage());

            return;
        }

        session()->flash('estado', 'Solicitud enviada a la Capitanía de Puerto.');
        $this->redirectRoute('portal.ver', $solicitud, navigate: true);
    }

    public function with(): array
    {
        return [
            'embarcacion' => Embarcacion::find($this->embarcacionId),
            'proveedores' => Proveedor::query()->elegibles()->orderBy('razon_social')->get(),
            'tipos' => Solicitud::TIPOS_COMBUSTIBLE,
            'dias' => $this->opcionesDeDia(),
            'horas' => $this->opcionesDeHora(),
        ];
    }

    /** Próximos 14 días como botones (más la fecha guardada, si es otra). */
    protected function opcionesDeDia(): array
    {
        $hoy = now()->startOfDay();
        $dias = [];

        for ($i = 0; $i < 14; $i++) {
            $dia = $hoy->copy()->addDays($i);
            $dias[$dia->format('Y-m-d')] = [
                'arriba' => match ($i) {
                    0 => 'Hoy',
                    1 => 'Mañana',
                    default => ucfirst($dia->translatedFormat('l')),
                },
                'abajo' => $dia->translatedFormat('j M'),
            ];
        }

        if ($this->fecha !== '' && ! isset($dias[$this->fecha])) {
            $dia = Carbon::parse($this->fecha);
            $dias = [$this->fecha => [
                'arriba' => ucfirst($dia->translatedFormat('l')),
                'abajo' => $dia->translatedFormat('j M Y'),
            ]] + $dias;
        }

        return $dias;
    }

    /** Horas cada 30 minutos (más las horas guardadas, si no calzan). */
    protected function opcionesDeHora(): array
    {
        $horas = [];

        for ($m = 0; $m < 24 * 60; $m += 30) {
            $horas[] = sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
        }

        foreach ([$this->hora_inicio, $this->hora_termino] as $hora) {
            if ($hora !== '' && ! in_array($hora, $horas, true)) {
                $horas[] = $hora;
            }
        }

        sort($horas);

        return $horas;
    }
}; ?>

<div>
    <div class="mb-6">
        <h1 class="text-2xl font-semibold">{{ $solicitud ? "Corregir solicitud #{$solicitud->id}" : 'Nueva solicitud' }}</h1>
        <p class="text-sm text-gray-500">Anexo A: autorización para faena de combustible</p>
    </div>

    <div>
        <form wire:submit="enviar" class="space-y-6">
            @error('envio')
                <div class="rounded-md bg-red-50 p-4 text-sm text-red-700">{{ $message }}</div>
            @enderror

            @if ($solicitud?->estado === \App\Enums\EstadoSolicitud::Observada)
                <div class="rounded-md bg-yellow-50 p-4 text-sm text-yellow-800">
                    Observación de la Capitanía: {{ $solicitud->historial()->first()?->motivo }}
                </div>
            @endif

            <section class="bg-white shadow-sm sm:rounded-lg p-6 space-y-4">
                <h3 class="font-medium text-gray-900">Embarcación y proveedor</h3>

                <p class="text-sm">
                    <strong>{{ $embarcacion->matricula }}</strong> · {{ $embarcacion->nombre }}
                    @if ($embarcacion->senal_llamada) · Señal de llamada {{ $embarcacion->senal_llamada }} @endif
                </p>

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

                <fieldset>
                    <legend class="block font-medium text-sm text-gray-700">Día de la faena</legend>
                    <div class="mt-1 grid grid-cols-3 sm:grid-cols-7 gap-2">
                        @foreach ($dias as $valor => $dia)
                            <label wire:key="dia-{{ $valor }}" class="cursor-pointer">
                                <input type="radio" wire:model="fecha" value="{{ $valor }}" class="peer sr-only">
                                <span class="block rounded-md border border-gray-300 bg-white px-2 py-2 text-center text-sm leading-tight peer-checked:border-gray-800 peer-checked:bg-gray-800 peer-checked:text-white peer-focus-visible:ring-2 peer-focus-visible:ring-indigo-500">
                                    <span class="block font-medium">{{ $dia['arriba'] }}</span>
                                    <span class="block text-xs opacity-75">{{ $dia['abajo'] }}</span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                    <x-input-error :messages="$errors->get('fecha')" class="mt-2" />
                </fieldset>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <x-input-label for="hora_inicio" value="Hora de inicio" />
                        <select id="hora_inicio" wire:model="hora_inicio" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm">
                            <option value="">Elegir…</option>
                            @foreach ($horas as $hora)
                                <option value="{{ $hora }}">{{ $hora }}</option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('hora_inicio')" class="mt-2" />
                    </div>
                    <div>
                        <x-input-label for="hora_termino" value="Hora de término" />
                        <select id="hora_termino" wire:model="hora_termino" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm">
                            <option value="">Elegir…</option>
                            @foreach ($horas as $hora)
                                <option value="{{ $hora }}">{{ $hora }}</option>
                            @endforeach
                        </select>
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

            <div class="flex items-center justify-between gap-3">
                <a href="{{ route('portal.solicitudes') }}" wire:navigate class="text-sm text-gray-600 hover:underline">Volver a mis solicitudes</a>
                <x-primary-button>Enviar a Capitanía</x-primary-button>
            </div>
        </form>
    </div>
</div>
