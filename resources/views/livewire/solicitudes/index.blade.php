<?php

use App\Enums\EstadoSolicitud;
use App\Models\Solicitud;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] class extends Component
{
    use WithPagination;

    #[Url]
    public string $estado = '';

    public function updatedEstado(): void
    {
        $this->resetPage();
    }

    public function with(): array
    {
        $usuario = auth()->user();

        return [
            'usuario' => $usuario,
            'estados' => EstadoSolicitud::cases(),
            'solicitudes' => Solicitud::query()
                ->visiblesPara($usuario)
                ->with(['embarcacion', 'proveedor'])
                ->when($this->estado !== '', fn ($q) => $q->where('estado', $this->estado))
                ->orderByDesc('inicio_programado')
                ->paginate(20),
        ];
    }
}; ?>

<div>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Solicitudes de faena de combustible</h2>
            @if ($usuario->rol->esSolicitante())
                <a href="{{ route('solicitudes.crear') }}" wire:navigate
                   class="inline-flex items-center px-4 py-2 bg-gray-800 rounded-md text-xs font-semibold text-white uppercase tracking-widest hover:bg-gray-700">
                    Nueva solicitud
                </a>
            @endif
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-4">
            <div class="px-4 sm:px-0">
                <label for="estado" class="text-sm text-gray-600">Estado</label>
                <select id="estado" wire:model.live="estado" class="ms-2 border-gray-300 rounded-md shadow-sm text-sm">
                    <option value="">Todos</option>
                    @foreach ($estados as $opcion)
                        <option value="{{ $opcion->value }}">{{ $opcion->etiquetaPara($usuario->rol) }}</option>
                    @endforeach
                </select>
            </div>

            <div class="bg-white shadow-sm sm:rounded-lg overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-left text-gray-600">
                        <tr>
                            <th class="px-4 py-3 font-medium">N.°</th>
                            <th class="px-4 py-3 font-medium">Embarcación</th>
                            <th class="px-4 py-3 font-medium">Fecha y horario</th>
                            <th class="px-4 py-3 font-medium">Sitio</th>
                            <th class="px-4 py-3 font-medium">Litros</th>
                            <th class="px-4 py-3 font-medium">Proveedor</th>
                            <th class="px-4 py-3 font-medium">Estado</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($solicitudes as $solicitud)
                            <tr wire:key="solicitud-{{ $solicitud->id }}" class="hover:bg-gray-50">
                                <td class="px-4 py-3">
                                    <a href="{{ route('solicitudes.ver', $solicitud) }}" wire:navigate class="text-indigo-600 hover:underline">#{{ $solicitud->id }}</a>
                                </td>
                                <td class="px-4 py-3">{{ $solicitud->embarcacion->nombre }} <span class="text-gray-500">{{ $solicitud->embarcacion->matricula }}</span></td>
                                <td class="px-4 py-3">{{ $solicitud->inicio_programado->format('d-m-Y H:i') }} a {{ $solicitud->termino_programado->format('H:i') }}</td>
                                <td class="px-4 py-3">{{ $solicitud->sitio }} ({{ $solicitud->posicion_abarloada }}.ª)</td>
                                <td class="px-4 py-3">{{ number_format($solicitud->cantidad_litros, 0, ',', '.') }}</td>
                                <td class="px-4 py-3">{{ $solicitud->proveedor->razon_social }}</td>
                                <td class="px-4 py-3"><x-estado-badge :estado="$solicitud->estado" :rol="$usuario->rol" /></td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-4 py-8 text-center text-gray-500">No hay solicitudes.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{ $solicitudes->links() }}
        </div>
    </div>
</div>
