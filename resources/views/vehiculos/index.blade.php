<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Mis vehículos</h2>
        <p class="mt-1 text-sm text-gray-600">{{ $proveedor->razon_social }} · RUT {{ $proveedor->rut }}</p>
    </x-slot>

    <div class="py-8">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div class="space-y-4">
                @if (session('estado'))
                    <div class="rounded-md bg-green-50 p-4 text-sm text-green-700">{{ session('estado') }}</div>
                @endif

                @if ($impedimentos)
                    <div class="rounded-md bg-yellow-50 p-4 text-sm text-yellow-800">
                        <p class="font-medium">Por ahora la Capitanía no puede autorizarte faenas:</p>
                        <ul class="mt-2 list-disc ps-5">
                            @unless ($proveedor->secVigenteAl(now()))
                                <li>Falta la inscripción SEC vigente de la empresa, aprobada por la Administración del puerto.</li>
                            @endunless
                            @unless ($vehiculos->contains(fn ($vehiculo) => $vehiculo->estaAlDia()))
                                <li>Falta al menos un camión aprobado con todos sus documentos vigentes.</li>
                            @endunless
                        </ul>
                    </div>
                @endif

                <section class="bg-white shadow-sm sm:rounded-lg p-6 space-y-4">
                    <h3 class="font-medium text-gray-900">Inscripción SEC de la empresa</h3>
                    <p class="text-sm">
                        @if ($proveedor->sec_sin_vencimiento || $proveedor->sec_vence)
                            N.° {{ $proveedor->sec_numero ?? 'sin dato' }} ·
                            <span @class(['text-red-600 font-medium' => ! $proveedor->secVigenteAl(now()), 'text-green-700' => $proveedor->secVigenteAl(now())])>{{ $proveedor->sec_sin_vencimiento ? 'vigente, sin fecha de vencimiento' : ($proveedor->secVigenteAl(now()) ? 'vigente hasta ' : 'venció ').$proveedor->sec_vence->format('d-m-Y') }}</span>
                        @else
                            <span class="text-gray-600">Aún no hay una inscripción aprobada.</span>
                        @endif
                    </p>
                    @if ($inscripcion && $inscripcion->estado !== \App\Enums\EstadoVehiculo::Aprobado)
                        <p @class(['rounded-md p-3 text-sm', 'bg-yellow-50 text-yellow-800' => ! $inscripcion->motivo_rechazo, 'bg-red-50 text-red-700' => $inscripcion->motivo_rechazo])>
                            <a href="{{ route('inscripciones.archivo', $inscripcion, false) }}" target="_blank" rel="noopener" class="underline">N.° {{ $inscripcion->numero }}</a>:
                            {{ $inscripcion->motivo_rechazo ? 'rechazada. Motivo: '.$inscripcion->motivo_rechazo : 'pendiente de aprobación por la Administración del puerto.' }}
                        </p>
                    @endif
                    @php($erroresSec = $errors->getBag('inscripcion'))
                    <details @if ($erroresSec->isNotEmpty() || (! $inscripcion && ! $proveedor->secVigenteAl(now()))) open @endif>
                        <summary class="cursor-pointer text-sm text-indigo-600">Enviar inscripción</summary>
                        <form method="POST" action="{{ route('vehiculos.inscripcion', [], false) }}" enctype="multipart/form-data" class="mt-4 space-y-3">
                            @csrf
                            <p class="text-sm text-gray-600">Es la de la empresa como transportista de combustibles, distinta de la de cada camión.</p>
                            <div>
                                <x-input-label for="sec-archivo" value="Archivo (PDF o foto, máximo 6 MB)" />
                                <input id="sec-archivo" type="file" name="archivo" accept=".pdf,.jpg,.jpeg,.png" required
                                    class="mt-1 block w-full text-sm text-gray-600 file:me-3 file:rounded-md file:border-0 file:bg-gray-100 file:px-3 file:py-2 file:text-sm file:text-gray-800">
                                <x-input-error :messages="$erroresSec->get('archivo')" class="mt-2" />
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <x-input-label for="sec-numero" value="N.° de inscripción" />
                                    <x-text-input id="sec-numero" name="numero" :value="old('numero')" required class="mt-1 block w-full" />
                                    <x-input-error :messages="$erroresSec->get('numero')" class="mt-2" />
                                </div>
                                <div>
                                    <x-input-label for="sec-vence" value="Vence el" />
                                    <x-text-input id="sec-vence" type="date" name="vence" :value="old('vence')" :min="now()->format('Y-m-d')" class="mt-1 block w-full" />
                                    <x-input-error :messages="$erroresSec->get('vence')" class="mt-2" />
                                </div>
                            </div>
                            <label class="flex items-center gap-2 text-sm text-gray-600">
                                <input type="checkbox" name="sin_vencimiento" value="1" @checked(old('sin_vencimiento')) class="rounded border-gray-300">
                                No indica fecha de vencimiento
                            </label>
                            <x-primary-button>Enviar a aprobación</x-primary-button>
                        </form>
                    </details>
                </section>

                @forelse ($vehiculos as $vehiculo)
                    @php($bolsa = "vehiculo{$vehiculo->id}")
                    <section class="bg-white shadow-sm sm:rounded-lg p-6 space-y-4">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <h3 class="font-mono text-lg font-semibold">{{ $vehiculo->patente }}</h3>
                            <span @class([
                                'rounded-full px-2.5 py-0.5 text-xs font-medium',
                                'bg-yellow-100 text-yellow-800' => $vehiculo->estado === \App\Enums\EstadoVehiculo::Pendiente,
                                'bg-green-100 text-green-800' => $vehiculo->estado === \App\Enums\EstadoVehiculo::Aprobado,
                                'bg-red-100 text-red-800' => $vehiculo->estado === \App\Enums\EstadoVehiculo::Rechazado,
                            ])>{{ $vehiculo->estado->etiqueta() }}</span>
                        </div>

                        @if ($vehiculo->motivo_rechazo)
                            <p class="rounded-md bg-red-50 p-3 text-sm text-red-700">Motivo: {{ $vehiculo->motivo_rechazo }}. Corrige los documentos para que se revise de nuevo.</p>
                        @endif

                        <x-vehiculo.documentos :vehiculo="$vehiculo" />

                        @if ($vehiculo->estado === \App\Enums\EstadoVehiculo::Aprobado && ! $vehiculo->estaAlDia())
                            <p class="text-sm text-red-700">No puedes enviar este camión hasta actualizar lo vencido.</p>
                        @endif

                        <details @if ($errors->getBag($bolsa)->isNotEmpty()) open @endif>
                            <summary class="cursor-pointer text-sm text-indigo-600">Actualizar documentos</summary>
                            <form method="POST" action="{{ route('vehiculos.update', $vehiculo, false) }}" enctype="multipart/form-data" class="mt-4 space-y-4">
                                @csrf
                                @method('PUT')
                                <p class="text-sm text-gray-600">Adjunta solo los que cambian. El vehículo volverá a quedar pendiente de aprobación.</p>
                                <x-input-error :messages="$errors->getBag($bolsa)->get('documentos')" />
                                <x-vehiculo.campos :prefijo="$bolsa" :bolsa="$bolsa" :con-valores="$errors->getBag($bolsa)->isNotEmpty()" />
                                <x-primary-button>Guardar documentos</x-primary-button>
                            </form>
                        </details>

                        <form method="POST" action="{{ route('vehiculos.destroy', $vehiculo, false) }}" onsubmit="return confirm('¿Eliminar el vehículo {{ $vehiculo->patente }} y sus documentos?')">
                            @csrf
                            @method('DELETE')
                            <button class="text-sm text-red-600 hover:underline">Eliminar vehículo</button>
                        </form>
                    </section>
                @empty
                    <div class="bg-white shadow-sm sm:rounded-lg p-6 text-sm text-gray-600">Aún no has ingresado vehículos.</div>
                @endforelse
            </div>

            <form method="POST" action="{{ route('vehiculos.store', [], false) }}" enctype="multipart/form-data" class="bg-white shadow-sm sm:rounded-lg p-6 space-y-4 self-start">
                @csrf
                <h3 class="font-medium text-gray-900">Ingresar un vehículo</h3>
                <div>
                    <x-input-label for="patente" value="Patente" />
                    <x-text-input id="patente" name="patente" :value="old('patente')" required autocomplete="off" placeholder="BBCL23" class="mt-1 block w-full uppercase" />
                    <x-input-error :messages="$errors->get('patente')" class="mt-2" />
                </div>
                <x-vehiculo.campos prefijo="nuevo" obligatorios :con-valores="$errors->isNotEmpty()" />
                @if ($errors->isNotEmpty())
                    <p class="text-sm text-gray-600">Vuelve a adjuntar los archivos: el navegador no los conserva cuando hay un error.</p>
                @endif
                <div class="flex justify-end">
                    <x-primary-button>Enviar a aprobación</x-primary-button>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
