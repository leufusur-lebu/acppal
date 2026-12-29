@props(['disabled' => false])

{{--
    Fecha con tres listas (día, mes y año) en vez del calendario del navegador, que en el celular cuesta usar.
    El valor viaja en un campo oculto con el name o el wire:model originales, en formato AAAA-MM-DD
    (resources/js/fecha.js lo arma al cambiar las listas). Con wire:model hay que pasar también :value.
--}}
@php
    $id = $attributes->get('id');
    $valor = (string) $attributes->get('value');
    $partes = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $valor, $m) ? ['a' => (int) $m[1], 'm' => (int) $m[2], 'd' => (int) $m[3]] : null;
    $min = $attributes->get('min');
    $desde = $min ? (int) substr($min, 0, 4) : now()->year - 1;
    $hasta = now()->year + 10;
    $anios = range($desde, $hasta);

    if ($partes && ! in_array($partes['a'], $anios, true)) {
        $anios[] = $partes['a'];
        sort($anios);
    }

    $meses = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
    $requerido = (bool) $attributes->get('required');
    $clase = 'border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm ps-2 pe-7';
@endphp

<div data-campo-fecha class="{{ trim(preg_replace('/(^|\s)block(?=\s|$)/', ' ', (string) $attributes->get('class'))) }} flex flex-wrap gap-2">
    <select id="{{ $id }}" data-parte="d" aria-label="Día" @required($requerido) @disabled($disabled) class="{{ $clase }} w-20">
        <option value="">Día</option>
        @foreach (range(1, 31) as $d)
            <option value="{{ $d }}" @selected($partes && $partes['d'] === $d)>{{ $d }}</option>
        @endforeach
    </select>
    <select data-parte="m" aria-label="Mes" @required($requerido) @disabled($disabled) class="{{ $clase }} min-w-[8rem] flex-1">
        <option value="">Mes</option>
        @foreach ($meses as $i => $mes)
            <option value="{{ $i + 1 }}" @selected($partes && $partes['m'] === $i + 1)>{{ $mes }}</option>
        @endforeach
    </select>
    <select data-parte="a" aria-label="Año" @required($requerido) @disabled($disabled) class="{{ $clase }} w-24">
        <option value="">Año</option>
        @foreach ($anios as $a)
            <option value="{{ $a }}" @selected($partes && $partes['a'] === $a)>{{ $a }}</option>
        @endforeach
    </select>
    <input type="hidden" data-fecha {{ $attributes->except(['id', 'type', 'class', 'required', 'min', 'max']) }} value="{{ $valor }}">
</div>
