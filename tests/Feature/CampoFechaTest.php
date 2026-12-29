<?php

use Illuminate\Support\Facades\Blade;

test('un campo de fecha se muestra como día, mes y año con el valor en un campo oculto', function () {
    $html = Blade::render('<x-text-input id="vence" type="date" name="vence" value="2031-03-05" min="2026-12-29" required class="mt-1 block w-full" />');

    expect($html)
        ->toContain('data-campo-fecha')
        ->toContain('<option value="5" selected')
        ->toContain('marzo')
        ->toContain('<option value="2031" selected')
        ->toContain('id="vence"')
        ->toContain('name="vence"')
        ->toContain('value="2031-03-05"')
        ->not->toContain('type="date"')
        ->not->toContain('<option value="2025"');
});

test('el año guardado aparece aunque quede fuera del rango', function () {
    $html = Blade::render('<x-text-input type="date" id="f" wire:model="f" value="2010-01-01" />');

    expect($html)->toContain('<option value="2010" selected')->toContain('wire:model="f"');
});

test('los demás tipos de campo no cambian', function () {
    expect(Blade::render('<x-text-input id="n" name="n" />'))->toContain('<input')->not->toContain('data-campo-fecha');
});
