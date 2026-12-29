@props(['disabled' => false])

@if ($attributes->get('type') === 'date')
    <x-fecha-input :disabled="$disabled" {{ $attributes }} />
@else
    <input @disabled($disabled) {{ $attributes->merge(['class' => 'border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm']) }}>
@endif
