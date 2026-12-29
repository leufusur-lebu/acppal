<?php

use App\Enums\EstadoSolicitud;
use App\Enums\Rol;
use App\Exceptions\TransicionNoPermitida;
use App\Models\Solicitud;
use App\Support\PortalProveedor;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

/**
 * Detalle de una faena para el proveedor, que la marca terminada al finalizar la carga.
 */
new #[Layout('layouts.portal')] class extends Component
{
    public Solicitud $solicitud;

    public function mount(Solicitud $solicitud): void
    {
        $this->solicitud = $solicitud;
        $vehiculo = PortalProveedor::vehiculo();

        if ($vehiculo === null) {
            $this->redirectRoute('proveedor.ingresar', navigate: true);
            $this->skipRender();

            return;
        }

        abort_unless($solicitud->esVisiblePara($vehiculo), 403);
    }

    public function terminar(): void
    {
        $vehiculo = PortalProveedor::vehiculo() ?? abort(403);

        try {
            $this->solicitud->cambiarEstado(EstadoSolicitud::Terminada, $vehiculo);
        } catch (TransicionNoPermitida $e) {
            $this->addError('accion', $e->getMessage());

            return;
        }

        session()->flash('estado', 'Faena marcada como terminada.');
        $this->solicitud->refresh();
    }

    public function with(): array
    {
        $vehiculo = PortalProveedor::vehiculo();
        abort_unless($vehiculo && $this->solicitud->esVisiblePara($vehiculo), 403);
        $this->solicitud->load(['embarcacion', 'proveedor', 'persona', 'autorizadaPor', 'historial.usuario', 'historial.persona']);

        return [
            'rol' => Rol::Proveedor,
            'puedeTerminar' => in_array(EstadoSolicitud::Terminada, $this->solicitud->accionesDisponiblesPara($vehiculo), true),
        ];
    }
}; ?>

<div>
    <div class="mb-6 flex items-center justify-between gap-4">
        <div>
            <a href="{{ route('proveedor.faenas') }}" wire:navigate class="text-sm text-indigo-600 hover:underline">Faenas</a>
            <h1 class="text-2xl font-semibold">Faena #{{ $solicitud->id }} · {{ $solicitud->embarcacion->nombre }}</h1>
        </div>
        <x-estado-badge :estado="$solicitud->estado" :rol="$rol" class="text-sm" />
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 space-y-6">
            @if (session('estado'))
                <div class="rounded-md bg-green-50 p-4 text-sm text-green-700">{{ session('estado') }}</div>
            @endif

            <x-solicitud.detalle :solicitud="$solicitud" />
        </div>

        <div class="space-y-6">
            @if ($puedeTerminar || $errors->has('accion'))
                <section class="bg-white shadow-sm sm:rounded-lg p-6 space-y-4">
                    <h3 class="font-medium text-gray-900">Al finalizar la carga</h3>
                    @error('accion')
                        <div class="rounded-md bg-red-50 p-3 text-sm text-red-700">{{ $message }}</div>
                    @enderror
                    @if ($puedeTerminar)
                        <button type="button" wire:click="terminar" wire:confirm="¿Marcar esta faena como terminada? No se puede deshacer."
                            class="w-full px-4 py-2 rounded-md text-sm font-medium bg-gray-800 text-white hover:bg-gray-700">
                            Marcar terminada
                        </button>
                    @endif
                </section>
            @endif

            <x-solicitud.historial :solicitud="$solicitud" :rol="$rol" />
        </div>
    </div>
</div>
