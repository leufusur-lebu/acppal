<?php

use App\Enums\Rol;
use App\Models\Solicitud;
use App\Models\Vehiculo;
use App\Support\PortalProveedor;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;
use Livewire\WithPagination;

/**
 * Faenas autorizadas para la empresa del vehículo identificado, y las patentes de la empresa.
 */
new #[Layout('layouts.portal')] class extends Component
{
    use WithPagination;

    public string $patente = '';

    public function mount(): void
    {
        if (PortalProveedor::vehiculo() === null) {
            $this->redirectRoute('proveedor.ingresar', navigate: true);
        }
    }

    /** Agrega otra patente de la empresa, que queda pendiente de la Administración. */
    public function agregarPatente(): void
    {
        $vehiculo = PortalProveedor::vehiculo() ?? abort(403);
        $this->resetValidation();
        $patente = Vehiculo::normalizarPatente($this->patente);

        if ($patente === null) {
            $this->addError('patente', Vehiculo::MENSAJE_FORMATO);

            return;
        }

        if ($vehiculo->proveedor->vehiculos()->where('patente', $patente)->exists()) {
            $this->addError('patente', "La patente {$patente} ya está en la lista.");

            return;
        }

        $clave = 'proveedor-agregar:'.$vehiculo->proveedor_id;

        if (RateLimiter::tooManyAttempts($clave, 20)) {
            $this->addError('patente', 'Demasiadas solicitudes. Vuelve a intentarlo más tarde.');

            return;
        }

        RateLimiter::hit($clave, 3600);
        $vehiculo->proveedor->vehiculos()->create([
            'patente' => $patente,
            'contacto' => "Pedida desde el vehículo {$vehiculo->patente}",
        ]);
        $this->patente = '';
        session()->flash('estado', "Patente {$patente} enviada a la Administración para su aprobación.");
    }

    public function salir(): void
    {
        PortalProveedor::salir();
        $this->redirectRoute('proveedor.ingresar', navigate: true);
    }

    public function with(): array
    {
        $vehiculo = PortalProveedor::vehiculo();

        return [
            'vehiculo' => $vehiculo,
            'rol' => Rol::Proveedor,
            'vehiculos' => $vehiculo?->proveedor->vehiculos ?? collect(),
            // Sin vehículo (sesión terminada o patente retirada) el listado queda vacío
            'solicitudes' => Solicitud::query()
                ->deProveedor($vehiculo?->proveedor_id ?? 0)
                ->with('embarcacion')
                ->orderByDesc('inicio_programado')
                ->paginate(20),
        ];
    }
}; ?>

<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-semibold">Faenas de {{ $vehiculo?->proveedor->razon_social }}</h1>
            <p class="text-sm text-gray-600">RUT {{ $vehiculo?->proveedor->rut }} · Patente {{ $vehiculo?->patente }}</p>
        </div>
        <button type="button" wire:click="salir" class="text-sm text-gray-600 hover:underline">Salir</button>
    </div>

    @if ($vehiculo && ! $vehiculo->proveedor->secVigenteAl(now()))
        <div class="rounded-md bg-yellow-50 p-4 text-sm text-yellow-800">
            Tu autorización SEC no está vigente en el sistema, así que la Capitanía no puede autorizar nuevas faenas. Actualízala con la Administración del puerto.
        </div>
    @endif

    <div class="bg-white shadow-sm sm:rounded-lg overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50 text-left text-gray-600">
                <tr>
                    <th class="px-4 py-3 font-medium">N.°</th>
                    <th class="px-4 py-3 font-medium">Estado</th>
                    <th class="px-4 py-3 font-medium">Matrícula</th>
                    <th class="px-4 py-3 font-medium">Fecha y horario</th>
                    <th class="px-4 py-3 font-medium">Sitio</th>
                    <th class="px-4 py-3 font-medium">Litros</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($solicitudes as $solicitud)
                    <tr wire:key="solicitud-{{ $solicitud->id }}" class="hover:bg-gray-50">
                        <td class="px-4 py-3"><a href="{{ route('proveedor.ver', $solicitud) }}" wire:navigate class="text-indigo-600 hover:underline">#{{ $solicitud->id }}</a></td>
                        <td class="px-4 py-3 whitespace-nowrap"><x-estado-badge :estado="$solicitud->estado" :rol="$rol" /></td>
                        <td class="px-4 py-3">{{ $solicitud->embarcacion->matricula }} <span class="text-gray-500">{{ $solicitud->embarcacion->nombre }}</span></td>
                        <td class="px-4 py-3">{{ $solicitud->inicio_programado->format('d-m-Y H:i') }} a {{ $solicitud->termino_programado->format('H:i') }}</td>
                        <td class="px-4 py-3">{{ $solicitud->sitio }} ({{ $solicitud->posicion_abarloada }}.ª)</td>
                        <td class="px-4 py-3">{{ number_format($solicitud->cantidad_litros, 0, ',', '.') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-8 text-center text-gray-500">Aún no hay faenas autorizadas para tu empresa.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $solicitudes->links() }}

    <section class="bg-white shadow-sm sm:rounded-lg p-6 space-y-4">
        <h2 class="font-medium text-gray-900">Vehículos de la empresa</h2>

        @if (session('estado'))
            <div class="rounded-md bg-green-50 p-4 text-sm text-green-700">{{ session('estado') }}</div>
        @endif

        <ul class="divide-y divide-gray-100 text-sm">
            @foreach ($vehiculos as $otro)
                <li wire:key="vehiculo-{{ $otro->id }}" class="flex items-center justify-between py-2">
                    <span class="font-mono">{{ $otro->patente }}</span>
                    <span @class(['text-green-700' => $otro->estaAprobado(), 'text-yellow-700' => ! $otro->estaAprobado()])>{{ $otro->estaAprobado() ? 'Aprobada' : 'Pendiente de aprobación' }}</span>
                </li>
            @endforeach
        </ul>

        <form wire:submit="agregarPatente">
            <x-input-label for="patente" value="Agregar otra patente" />
            <div class="mt-1 flex gap-2 max-w-sm">
                <x-text-input id="patente" wire:model="patente" autocomplete="off" class="block w-full min-w-0 uppercase" />
                <x-secondary-button type="submit">Agregar</x-secondary-button>
            </div>
            <x-input-error :messages="$errors->get('patente')" class="mt-2" />
            <p class="mt-1 text-xs text-gray-500">Podrás ingresar con ella cuando la Administración del puerto la apruebe.</p>
        </form>
    </section>
</div>
