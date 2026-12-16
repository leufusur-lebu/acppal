<?php

use App\Enums\Rol;
use App\Models\Embarcacion;
use App\Models\Persona;
use App\Support\Captcha;
use App\Support\Portal;
use App\Support\Rut;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

/**
 * Ingreso al portal sin cuenta: RUT, calidad (armador o capitán), matrícula y captcha.
 * Si el RUT ya tiene matrículas, se elige una de ellas o se ingresa una nueva.
 */
new #[Layout('layouts.portal')] class extends Component
{
    public int $paso = 1;

    public string $rut = '';

    public ?int $personaId = null;

    /** Id de una matrícula ya vinculada, o 'nueva'. */
    public string $eleccion = '';

    public string $nombre = '';
    public string $telefono = '';
    public string $email = '';
    public string $calidad = '';
    public string $matricula = '';
    public bool $matriculaRegistrada = false;
    public string $nombre_embarcacion = '';
    public string $senal_llamada = '';

    /** Pregunta de la suma, o null cuando se usa Turnstile. */
    public ?string $pregunta = null;
    public string $captcha = '';

    public function mount(): void
    {
        if ($persona = Portal::persona()) {
            $this->rut = $persona->rut;
            $this->identificar();
        }
    }

    public function identificar(): void
    {
        $clave = 'portal-rut:'.request()->ip();

        if (RateLimiter::tooManyAttempts($clave, 20)) {
            $this->addError('rut', 'Demasiados intentos. Espera un minuto y vuelve a intentarlo.');

            return;
        }

        RateLimiter::hit($clave);

        $rut = Rut::normalizar($this->rut);

        if ($rut === null) {
            $this->addError('rut', 'El RUT no es válido.');

            return;
        }

        $this->rut = $rut;
        $persona = Persona::where('rut', $rut)->first();
        $this->personaId = $persona?->id;
        $this->eleccion = $persona?->embarcaciones()->exists() ? '' : 'nueva';
        $this->pregunta = Captcha::nueva();
        $this->paso = 2;
    }

    public function updatedMatricula(): void
    {
        $this->matriculaRegistrada = $this->matricula !== ''
            && Embarcacion::where('matricula', Embarcacion::normalizarMatricula($this->matricula))->exists();
    }

    public function volver(): void
    {
        Portal::salir();
        $this->reset();
    }

    public function continuar(): void
    {
        $persona = $this->personaId ? Persona::find($this->personaId) : null;
        $nueva = $this->eleccion === 'nueva';
        $this->updatedMatricula();

        $this->validate([
            'eleccion' => ['required', $nueva ? 'in:nueva' : Rule::in($persona?->embarcaciones()->pluck('embarcaciones.id')->map(fn ($id) => (string) $id) ?? [])],
            'nombre' => [$persona ? 'nullable' : 'required', 'string', 'max:255'],
            'telefono' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'calidad' => [$nueva ? 'required' : 'nullable', Rule::in(array_map(fn (Rol $rol) => $rol->value, Rol::solicitantes()))],
            'matricula' => [$nueva ? 'required' : 'nullable', 'string', 'max:30'],
            'nombre_embarcacion' => [$nueva && ! $this->matriculaRegistrada ? 'required' : 'nullable', 'string', 'max:255'],
            'senal_llamada' => ['nullable', 'string', 'max:30'],
            'captcha' => ['required'],
        ], [
            'eleccion.required' => 'Elige una matrícula o ingresa una nueva.',
            'calidad.required' => 'Indica si eres armador o capitán de la embarcación.',
            'nombre_embarcacion.required' => 'Esta matrícula no está registrada: indica el nombre de la embarcación.',
        ], [
            'nombre' => 'nombre',
            'matricula' => 'matrícula',
            'captcha' => 'verificación',
        ]);

        if (! Captcha::verificar($this->captcha)) {
            $this->reiniciarCaptcha();

            return;
        }

        [$persona, $embarcacion] = DB::transaction(function () use ($persona, $nueva) {
            $persona ??= Persona::create([
                'rut' => $this->rut,
                'nombre' => $this->nombre,
                'telefono' => $this->telefono ?: null,
                'email' => $this->email ?: null,
            ]);

            if (! $nueva) {
                return [$persona, $persona->embarcaciones()->findOrFail($this->eleccion)];
            }

            $embarcacion = Embarcacion::firstOrCreate(
                ['matricula' => Embarcacion::normalizarMatricula($this->matricula)],
                ['nombre' => $this->nombre_embarcacion, 'senal_llamada' => $this->senal_llamada ?: null],
            );
            $persona->vincular($embarcacion, Rol::from($this->calidad));

            return [$persona, $embarcacion];
        });

        Portal::iniciar($persona, $embarcacion);
        $this->redirectRoute('portal.formulario', navigate: true);
    }

    /** Con un RUT ya registrado, entra solo a revisar sus solicitudes (también pide el captcha). */
    public function verSolicitudes(): void
    {
        $persona = $this->personaId ? Persona::find($this->personaId) : null;
        abort_if($persona === null, 403);

        if (! Captcha::verificar($this->captcha)) {
            $this->reiniciarCaptcha();

            return;
        }

        Portal::iniciar($persona);
        $this->redirectRoute('portal.solicitudes', navigate: true);
    }

    private function reiniciarCaptcha(): void
    {
        $this->captcha = '';
        $this->pregunta = Captcha::nueva();
        $this->dispatch('captcha-reiniciar');
        $this->addError('captcha', $this->pregunta
            ? 'El resultado no es correcto. Responde la nueva pregunta.'
            : 'La verificación falló. Inténtalo de nuevo.');
    }

    public function with(): array
    {
        $persona = $this->personaId ? Persona::find($this->personaId) : null;

        return [
            'persona' => $persona,
            'embarcaciones' => $persona?->embarcaciones ?? collect(),
            'calidades' => Rol::solicitantes(),
            'turnstileSiteKey' => Captcha::usaTurnstile() ? config('services.turnstile.site_key') : null,
        ];
    }
}; ?>

<div class="max-w-xl mx-auto space-y-6">
    <div>
        <h1 class="text-2xl font-semibold">Solicitar autorización de faena de combustible</h1>
        <p class="mt-1 text-sm text-gray-600">Para armadores y capitanes. No necesitas cuenta: te identificas con tu RUT y la matrícula de la embarcación.</p>
    </div>

    @if ($paso === 1)
        <form wire:submit="identificar" class="bg-white shadow-sm sm:rounded-lg p-6 space-y-4">
            <div>
                <x-input-label for="rut" value="Tu RUT" />
                <x-text-input id="rut" wire:model="rut" placeholder="12.345.678-9" class="mt-1 block w-full" autofocus />
                <x-input-error :messages="$errors->get('rut')" class="mt-2" />
            </div>
            <div class="flex justify-end">
                <x-primary-button>Continuar</x-primary-button>
            </div>
        </form>
    @else
        <form wire:submit="continuar" class="bg-white shadow-sm sm:rounded-lg p-6 space-y-5">
            <div class="flex items-center justify-between text-sm">
                <span>RUT <strong>{{ $rut }}</strong>@if ($persona) · {{ $persona->nombre }}@endif</span>
                <button type="button" wire:click="volver" class="text-indigo-600 hover:underline">Cambiar RUT</button>
            </div>

            @if (! $persona)
                <div class="space-y-3">
                    <div>
                        <x-input-label for="nombre" value="Nombre completo" />
                        <x-text-input id="nombre" wire:model="nombre" class="mt-1 block w-full" />
                        <x-input-error :messages="$errors->get('nombre')" class="mt-2" />
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <x-input-label for="telefono" value="Teléfono (opcional)" />
                            <x-text-input id="telefono" wire:model="telefono" class="mt-1 block w-full" />
                        </div>
                        <div>
                            <x-input-label for="email" value="Correo (opcional)" />
                            <x-text-input id="email" type="email" wire:model="email" class="mt-1 block w-full" />
                            <x-input-error :messages="$errors->get('email')" class="mt-2" />
                        </div>
                    </div>
                </div>
            @endif

            @if ($embarcaciones->isNotEmpty())
                <fieldset class="space-y-2">
                    <legend class="text-sm font-medium text-gray-700">Embarcación</legend>
                    @foreach ($embarcaciones as $embarcacion)
                        <label wire:key="emb-{{ $embarcacion->id }}" class="flex items-center gap-3 rounded-md border border-gray-200 p-3">
                            <input type="radio" wire:model.live="eleccion" value="{{ $embarcacion->id }}">
                            <span><strong>{{ $embarcacion->matricula }}</strong> · {{ $embarcacion->nombre }}
                                <span class="text-gray-500">({{ \App\Enums\Rol::from($embarcacion->pivot->calidad)->etiqueta() }})</span></span>
                        </label>
                    @endforeach
                    <label class="flex items-center gap-3 rounded-md border border-gray-200 p-3">
                        <input type="radio" wire:model.live="eleccion" value="nueva">
                        <span>Ingresar otra matrícula</span>
                    </label>
                    <x-input-error :messages="$errors->get('eleccion')" class="mt-2" />
                </fieldset>
            @endif

            @if ($eleccion === 'nueva')
                <div class="space-y-3">
                    <fieldset>
                        <legend class="text-sm font-medium text-gray-700">Solicitas como</legend>
                        <div class="mt-2 flex gap-6">
                            @foreach ($calidades as $opcion)
                                <label class="inline-flex items-center gap-2">
                                    <input type="radio" wire:model="calidad" value="{{ $opcion->value }}">
                                    <span class="text-sm">{{ $opcion->etiqueta() }} de la embarcación</span>
                                </label>
                            @endforeach
                        </div>
                        <x-input-error :messages="$errors->get('calidad')" class="mt-2" />
                    </fieldset>

                    <div>
                        <x-input-label for="matricula" value="Número de matrícula" />
                        <x-text-input id="matricula" wire:model.blur="matricula" class="mt-1 block w-full uppercase" />
                        <x-input-error :messages="$errors->get('matricula')" class="mt-2" />
                        @if ($matriculaRegistrada)
                            <p class="mt-1 text-sm text-gray-500">Matrícula ya registrada en el sistema.</p>
                        @endif
                    </div>

                    @if ($matricula !== '' && ! $matriculaRegistrada)
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <x-input-label for="nombre_embarcacion" value="Nombre de la embarcación" />
                                <x-text-input id="nombre_embarcacion" wire:model="nombre_embarcacion" class="mt-1 block w-full" />
                                <x-input-error :messages="$errors->get('nombre_embarcacion')" class="mt-2" />
                            </div>
                            <div>
                                <x-input-label for="senal_llamada" value="Señal de llamada (opcional)" />
                                <x-text-input id="senal_llamada" wire:model="senal_llamada" class="mt-1 block w-full" />
                            </div>
                        </div>
                    @endif
                </div>
            @endif

            <div>
                @if ($turnstileSiteKey)
                    <div wire:ignore
                         x-data="{ widget: null }"
                         x-init="
                            const dibujar = () => { widget = turnstile.render($el, { sitekey: @js($turnstileSiteKey), language: 'es', callback: (token) => $wire.set('captcha', token, false) }) };
                            window.turnstile ? dibujar() : document.addEventListener('turnstile-listo', dibujar, { once: true });
                         "
                         x-on:captcha-reiniciar.window="window.turnstile && turnstile.reset(widget)"></div>
                    <script>window.acppalTurnstile = () => document.dispatchEvent(new Event('turnstile-listo'));</script>
                    <script src="https://challenges.cloudflare.com/turnstile/v0/api.js?onload=acppalTurnstile&render=explicit" async defer></script>
                @else
                    <x-input-label for="captcha" :value="'Verificación: '.$pregunta" />
                    <x-text-input id="captcha" wire:model="captcha" inputmode="numeric" class="mt-1 block w-32" />
                @endif
                <x-input-error :messages="$errors->get('captcha')" class="mt-2" />
            </div>

            <div class="flex items-center justify-between gap-3">
                @if ($persona)
                    <button type="button" wire:click="verSolicitudes" class="text-sm text-indigo-600 hover:underline">Solo ver mis solicitudes</button>
                @else
                    <span></span>
                @endif
                <x-primary-button>Continuar al formulario</x-primary-button>
            </div>
        </form>
    @endif
</div>
