{{-- Campo de RUT: agrega solo los puntos y el guion mientras se escribe (resources/js/rut.js) --}}
<x-text-input data-rut autocapitalize="characters" spellcheck="false" {{ $attributes->merge(['autocomplete' => 'off']) }} />
