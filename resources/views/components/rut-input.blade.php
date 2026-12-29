{{-- Campo de RUT: agrega solo los puntos y el guion, y avisa al salir del campo si no es válido (resources/js/rut.js) --}}
<x-text-input data-rut autocapitalize="characters" spellcheck="false" :aria-describedby="$attributes->get('id').'-alerta'"
    {{ $attributes->merge(['autocomplete' => 'off', 'class' => 'aria-[invalid=true]:border-red-500']) }} />
{{-- wire:ignore: el aviso lo maneja el navegador y no debe perderse cuando Livewire actualiza la página --}}
<div wire:ignore>
    <p id="{{ $attributes->get('id') }}-alerta" role="alert" class="text-sm text-red-600 mt-2 empty:hidden"></p>
</div>
