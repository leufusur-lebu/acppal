@props(['prefijo', 'obligatorios' => false, 'bolsa' => 'default', 'conValores' => false])

{{-- Archivo y vencimiento de cada documento exigido al camión --}}
@foreach (\App\Enums\TipoDocumento::cases() as $tipo)
    @php($campo = "documentos.{$tipo->value}")
    @php($id = "{$prefijo}-{$tipo->value}")
    <fieldset class="rounded-md border border-gray-200 p-4 space-y-3">
        <legend class="px-1 text-sm font-medium text-gray-900">{{ $tipo->etiqueta() }}</legend>
        <div>
            <x-input-label :for="$id.'-archivo'" value="Archivo (PDF o foto, máximo 6 MB)" />
            <input id="{{ $id }}-archivo" type="file" name="documentos[{{ $tipo->value }}][archivo]" accept=".pdf,.jpg,.jpeg,.png" @required($obligatorios)
                class="mt-1 block w-full text-sm text-gray-600 file:me-3 file:rounded-md file:border-0 file:bg-gray-100 file:px-3 file:py-2 file:text-sm file:text-gray-800">
            <x-input-error :messages="$errors->getBag($bolsa)->get($campo.'.archivo')" class="mt-2" />
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            @if ($tipo === \App\Enums\TipoDocumento::Sec)
                <div>
                    <x-input-label :for="$id.'-numero'" value="N.° de inscripción" />
                    <x-text-input :id="$id.'-numero'" name="documentos[sec][numero]" :value="$conValores ? old($campo.'.numero') : ''" :required="$obligatorios" class="mt-1 block w-full" />
                    <x-input-error :messages="$errors->getBag($bolsa)->get($campo.'.numero')" class="mt-2" />
                </div>
            @endif
            <div>
                <x-input-label :for="$id.'-vence'" value="Vence el" />
                <x-text-input :id="$id.'-vence'" type="date" name="documentos[{{ $tipo->value }}][vence]" :value="$conValores ? old($campo.'.vence') : ''" :min="now()->format('Y-m-d')" :required="$obligatorios && ! $tipo->puedeNoVencer()" class="mt-1 block w-full" />
                <x-input-error :messages="$errors->getBag($bolsa)->get($campo.'.vence')" class="mt-2" />
                @if ($tipo->puedeNoVencer())
                    <label class="mt-2 flex items-center gap-2 text-sm text-gray-600">
                        <input type="checkbox" name="documentos[{{ $tipo->value }}][sin_vencimiento]" value="1" @checked($conValores && old($campo.'.sin_vencimiento')) class="rounded border-gray-300">
                        No indica fecha de vencimiento
                    </label>
                @endif
            </div>
        </div>
    </fieldset>
@endforeach
