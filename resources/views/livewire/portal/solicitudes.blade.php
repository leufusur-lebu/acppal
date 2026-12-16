<?php

use App\Models\Solicitud;
use App\Support\Portal;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

/**
 * Solicitudes de las matrículas vinculadas al RUT identificado en el portal.
 */
new #[Layout('layouts.portal')] class extends Component
{
    public function mount(): void
    {
        if (Portal::persona() === null) {
            $this->redirectRoute('portal.ingresar', navigate: true);
        }
    }

    public function salir(): void
    {
        Portal::salir();
        $this->redirectRoute('portal.ingresar', navigate: true);
    }

    public function with(): array
    {
        $persona = Portal::persona();

        return [
            'persona' => $persona,
            'solicitudes' => $persona
                ? Solicitud::query()->deMatriculasDe($persona)->with('embarcacion')->orderByDesc('inicio_programado')->limit(50)->get()
                : collect(),
        ];
    }
}; ?>

<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-semibold">Mis solicitudes</h1>
            <p class="text-sm text-gray-600">{{ $persona?->nombre }} · RUT {{ $persona?->rut }}</p>
        </div>
        <div class="flex items-center gap-3">
            <button type="button" wire:click="salir" class="text-sm text-gray-600 hover:underline">Salir</button>
            <a href="{{ route('portal.ingresar') }}" wire:navigate
               class="inline-flex items-center px-4 py-2 bg-gray-800 rounded-md text-xs font-semibold text-white uppercase tracking-widest hover:bg-gray-700">
                Nueva solicitud
            </a>
        </div>
    </div>

    <div class="bg-white shadow-sm sm:rounded-lg overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50 text-left text-gray-600">
                <tr>
                    <th class="px-4 py-3 font-medium">N.°</th>
                    <th class="px-4 py-3 font-medium">Matrícula</th>
                    <th class="px-4 py-3 font-medium">Fecha y horario</th>
                    <th class="px-4 py-3 font-medium">Litros</th>
                    <th class="px-4 py-3 font-medium">Estado</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($solicitudes as $solicitud)
                    <tr wire:key="solicitud-{{ $solicitud->id }}" class="hover:bg-gray-50">
                        <td class="px-4 py-3"><a href="{{ route('portal.ver', $solicitud) }}" wire:navigate class="text-indigo-600 hover:underline">#{{ $solicitud->id }}</a></td>
                        <td class="px-4 py-3">{{ $solicitud->embarcacion->matricula }} <span class="text-gray-500">{{ $solicitud->embarcacion->nombre }}</span></td>
                        <td class="px-4 py-3">{{ $solicitud->inicio_programado->format('d-m-Y H:i') }} a {{ $solicitud->termino_programado->format('H:i') }}</td>
                        <td class="px-4 py-3">{{ number_format($solicitud->cantidad_litros, 0, ',', '.') }}</td>
                        <td class="px-4 py-3"><x-estado-badge :estado="$solicitud->estado" /></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-8 text-center text-gray-500">Aún no hay solicitudes para tus matrículas.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
