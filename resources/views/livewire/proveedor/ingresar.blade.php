<?php

use App\Models\Proveedor;
use App\Models\Vehiculo;
use App\Support\Captcha;
use App\Support\PortalProveedor;
use App\Support\Rut;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;

/**
 * Ingreso de proveedores sin cuenta: RUT de la empresa, patente del vehículo y captcha.
 * Si la patente aún no está enrolada, el proveedor pide enrolarla y queda pendiente de la Administración.
 */
new #[Layout('layouts.portal')] class extends Component
{
    public string $rut = '';
    public string $patente = '';

    /** Pregunta de la suma, o null cuando se usa Turnstile. */
    public ?string $pregunta = null;
    public string $captcha = '';

    /** Paso actual: 'ingreso', 'enrolar' (patente nueva) o 'pendiente'. */
    #[Locked]
    public string $paso = 'ingreso';
    #[Locked]
    public ?int $proveedorId = null;
    #[Locked]
    public string $patenteNueva = '';
    public string $contacto = '';

    public function mount(): void
    {
        if (PortalProveedor::vehiculo()) {
            $this->redirectRoute('proveedor.faenas', navigate: true);

            return;
        }

        $this->pregunta = Captcha::nueva();
    }

    public function ingresar(): void
    {
        $this->resetValidation();
        $rut = Rut::normalizar($this->rut);
        $patente = Vehiculo::normalizarPatente($this->patente);

        if ($rut === null) {
            $this->addError('rut', 'El RUT no es válido.');
        }

        if ($patente === null) {
            $this->addError('patente', Vehiculo::MENSAJE_FORMATO);
        }

        if ($rut === null || $patente === null) {
            return;
        }

        // La patente está a la vista en la calle: se limitan los intentos por conexión y por RUT
        $limites = ['proveedor-ip:'.request()->ip() => [10, 60], 'proveedor-rut:'.$rut => [30, 3600]];

        foreach ($limites as $clave => [$maximo]) {
            if (RateLimiter::tooManyAttempts($clave, $maximo)) {
                $minutos = (int) ceil(RateLimiter::availableIn($clave) / 60);
                $this->addError('rut', "Demasiados intentos. Vuelve a intentarlo en {$minutos} min.");

                return;
            }
        }

        if (! Captcha::verificar($this->captcha)) {
            $this->renovarCaptcha();
            $this->addError('captcha', $this->pregunta
                ? 'El resultado no es correcto. Responde la nueva pregunta.'
                : 'La verificación falló. Inténtalo de nuevo.');

            return;
        }

        $proveedor = Proveedor::where('rut', $rut)->first();
        $vehiculo = $proveedor?->vehiculos()->where('patente', $patente)->first();

        if (! $vehiculo?->estaAprobado()) {
            foreach ($limites as $clave => [, $segundos]) {
                RateLimiter::hit($clave, $segundos);
            }

            $this->renovarCaptcha();

            if ($proveedor === null) {
                $this->addError('rut', 'Este RUT no está registrado como proveedor. Pide a la Administración del puerto que registre tu empresa.');

                return;
            }

            $this->rut = $rut;
            $this->proveedorId = $proveedor->id;
            $this->patenteNueva = $patente;
            $this->paso = $vehiculo ? 'pendiente' : 'enrolar';

            return;
        }

        PortalProveedor::iniciar($vehiculo);
        $this->redirectRoute('proveedor.faenas', navigate: true);
    }

    /** Deja la patente pendiente. No da acceso: eso lo decide la Administración. */
    public function solicitarEnrolamiento(): void
    {
        abort_unless($this->paso === 'enrolar' && $this->proveedorId, 403);

        $this->validate(
            ['contacto' => ['required', 'string', 'max:120']],
            ['contacto.required' => 'Indica tu nombre y teléfono para que la Administración pueda confirmar.'],
        );

        $clave = 'proveedor-enrolar:'.request()->ip();

        if (RateLimiter::tooManyAttempts($clave, 10)) {
            $this->addError('contacto', 'Demasiadas solicitudes. Vuelve a intentarlo más tarde.');

            return;
        }

        RateLimiter::hit($clave, 3600);

        Proveedor::findOrFail($this->proveedorId)->vehiculos()
            ->firstOrCreate(['patente' => $this->patenteNueva], ['contacto' => $this->contacto]);
        $this->paso = 'pendiente';
    }

    public function volver(): void
    {
        $this->reset('paso', 'proveedorId', 'patenteNueva', 'patente', 'contacto');
        $this->resetValidation();
        $this->renovarCaptcha();
    }

    private function renovarCaptcha(): void
    {
        $this->captcha = '';
        $this->pregunta = Captcha::nueva();
        $this->dispatch('captcha-reiniciar');
    }
}; ?>

<div class="max-w-xl mx-auto space-y-6">
    <div>
        <h1 class="text-2xl font-semibold">Ingreso de proveedores de combustible</h1>
        <p class="mt-1 text-sm text-gray-600">No necesitas cuenta: usa el RUT de la empresa y la patente del vehículo con que trabajas.</p>
    </div>

    @if ($paso === 'pendiente')
        <div class="bg-white shadow-sm sm:rounded-lg p-6 space-y-4">
            <h2 class="font-medium text-gray-900">Patente {{ $patenteNueva }} pendiente de aprobación</h2>
            <p class="text-sm text-gray-600">La Administración del puerto debe aprobarla. Cuando lo haga, podrás ingresar aquí con el RUT {{ $rut }} y esta patente.</p>
            <x-secondary-button type="button" wire:click="volver">Usar otra patente</x-secondary-button>
        </div>
    @elseif ($paso === 'enrolar')
        <form wire:submit="solicitarEnrolamiento" class="bg-white shadow-sm sm:rounded-lg p-6 space-y-5">
            <div>
                <h2 class="font-medium text-gray-900">La patente {{ $patenteNueva }} aún no está enrolada</h2>
                <p class="mt-1 text-sm text-gray-600">Si es un vehículo de tu empresa (RUT {{ $rut }}), pide enrolarla. La Administración del puerto debe aprobarla antes de que puedas ingresar con ella.</p>
            </div>
            <div>
                <x-input-label for="contacto" value="Tu nombre y teléfono" />
                <x-text-input id="contacto" wire:model="contacto" class="mt-1 block w-full" autofocus />
                <x-input-error :messages="$errors->get('contacto')" class="mt-2" />
            </div>
            <div class="flex flex-wrap justify-end gap-3">
                <x-secondary-button type="button" wire:click="volver">Corregir patente</x-secondary-button>
                <x-primary-button>Pedir aprobación</x-primary-button>
            </div>
        </form>
    @else
    <form wire:submit="ingresar" class="bg-white shadow-sm sm:rounded-lg p-6 space-y-5">
        <div>
            <x-input-label for="rut" value="RUT del proveedor" />
            <x-text-input id="rut" wire:model="rut" placeholder="76.123.456-0" class="mt-1 block w-full" autofocus />
            <x-input-error :messages="$errors->get('rut')" class="mt-2" />
        </div>
        <div>
            <x-input-label for="patente" value="Patente del vehículo" />
            <x-text-input id="patente" wire:model="patente" placeholder="BBCL23" autocomplete="off" class="mt-1 block w-full uppercase" />
            <x-input-error :messages="$errors->get('patente')" class="mt-2" />
        </div>

        <x-captcha :pregunta="$pregunta" />

        <div class="flex justify-end">
            <x-primary-button>Ingresar</x-primary-button>
        </div>
    </form>
    @endif
</div>
