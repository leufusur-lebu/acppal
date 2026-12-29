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

                @unless ($proveedor->secVigenteAl(now()))
                    <div class="rounded-md bg-yellow-50 p-4 text-sm text-yellow-800">
                        Tu empresa aún no tiene una autorización SEC vigente y revisada, así que la Capitanía no puede autorizarle faenas.
                        Ingresa un vehículo con sus documentos y espera la aprobación de la Administración del puerto.
                    </div>
                @endunless

                @if ($vencidos->isNotEmpty())
                    <div class="rounded-md bg-red-50 p-4 text-sm text-red-700">
                        <p class="font-medium">La Capitanía no puede autorizarte faenas mientras tengas documentos vencidos:</p>
                        <ul class="mt-2 list-disc ps-5">
                            @foreach ($vencidos as $documento)
                                <li>{{ $documento->descripcion() }}</li>
                            @endforeach
                        </ul>
                        <p class="mt-2">Actualízalos, o elimina el vehículo si ya no trabajas con él.</p>
                    </div>
                @endif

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
