@props(['vehiculo'])

<ul class="space-y-1 text-sm">
    @foreach (\App\Enums\TipoDocumento::cases() as $tipo)
        @php($documento = $vehiculo->documento($tipo))
        <li>
            @if ($documento)
                <a href="{{ route('vehiculos.documento', $documento, false) }}" target="_blank" rel="noopener" class="text-indigo-600 hover:underline">{{ $tipo->etiqueta() }}</a>
                @if ($documento->numero) <span class="text-gray-500">N.° {{ $documento->numero }}</span> @endif
                <span @class(['text-gray-500' => $documento->estaVigente(), 'text-red-600 font-medium' => ! $documento->estaVigente()])>· {{ $documento->vence ? ($documento->estaVigente() ? 'vence ' : 'venció ').$documento->vence->format('d-m-Y') : 'sin fecha de vencimiento' }}</span>
            @else
                {{ $tipo->etiqueta() }} <span class="text-red-600">· falta</span>
            @endif
        </li>
    @endforeach
</ul>
