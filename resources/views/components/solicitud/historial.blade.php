@props(['solicitud', 'rol' => null])

<section class="bg-white shadow-sm sm:rounded-lg p-6">
    <h3 class="font-medium text-gray-900 mb-4">Historial</h3>
    <ol class="space-y-3 text-sm">
        @forelse ($solicitud->historial as $registro)
            <li wire:key="historial-{{ $registro->id }}">
                <x-estado-badge :estado="$registro->estado_nuevo" :rol="$rol" />
                <span class="text-gray-500">{{ $registro->created_at->format('d-m-Y H:i') }} · {{ $registro->autor() }}</span>
                @if ($registro->motivo)
                    <p class="mt-1 text-gray-700">{{ $registro->motivo }}</p>
                @endif
            </li>
        @empty
            <li class="text-gray-500">Creada el {{ $solicitud->created_at->format('d-m-Y H:i') }}. Aún sin cambios de estado.</li>
        @endforelse
    </ol>
</section>
