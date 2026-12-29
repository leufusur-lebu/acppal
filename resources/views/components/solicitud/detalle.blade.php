@props(['solicitud'])

<div class="space-y-6">
    <section class="bg-white shadow-sm sm:rounded-lg p-6">
        <h3 class="font-medium text-gray-900 mb-4">Datos de la faena (Anexo A)</h3>
        <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-3 text-sm">
            <div><dt class="text-gray-500">Embarcación</dt><dd>{{ $solicitud->embarcacion->nombre }}</dd></div>
            <div><dt class="text-gray-500">Señal de llamada · Matrícula</dt><dd>{{ $solicitud->embarcacion->senal_llamada }} · {{ $solicitud->embarcacion->matricula }}</dd></div>
            <div class="sm:col-span-2"><dt class="text-gray-500">Solicitante</dt><dd>{{ $solicitud->persona->nombre }}, RUT {{ $solicitud->persona->rut }} ({{ $solicitud->calidad_solicitante->etiqueta() }})@if ($solicitud->persona->telefono) · {{ $solicitud->persona->telefono }}@endif</dd></div>
            <div><dt class="text-gray-500">Sitio</dt><dd>{{ $solicitud->sitio }} ({{ $solicitud->posicion_abarloada }}.ª abarloada)</dd></div>
            <div><dt class="text-gray-500">Fecha y horario</dt><dd>{{ $solicitud->inicio_programado->format('d-m-Y H:i') }} a {{ $solicitud->termino_programado->format('H:i') }}</dd></div>
            <div><dt class="text-gray-500">Cantidad y tipo</dt><dd>{{ number_format($solicitud->cantidad_litros, 0, ',', '.') }} L de {{ $solicitud->tipo_combustible }}</dd></div>
            <div><dt class="text-gray-500">Proveedor</dt><dd>{{ $solicitud->proveedor->razon_social }} (SEC {{ $solicitud->proveedor->sec_sin_vencimiento ? 'sin vencimiento' : 'vence '.($solicitud->proveedor->sec_vence?->format('d-m-Y') ?? 'sin dato') }})</dd></div>
            @if ($solicitud->autorizada_at || $solicitud->vehiculo_patente)
                <div><dt class="text-gray-500">Camión</dt><dd>{{ $solicitud->vehiculo_patente ?? 'El proveedor aún no lo indica' }}</dd></div>
            @endif
            <div><dt class="text-gray-500">Responsable de vigilancia</dt><dd>{{ $solicitud->responsable_vigilancia }}</dd></div>
            <div><dt class="text-gray-500">Vigilancia especial</dt><dd>{{ $solicitud->vigilancia_especial ? 'Sí: '.$solicitud->vigilancia_motivo : 'No' }}</dd></div>
            @if ($solicitud->faena_simultanea)
                <div class="sm:col-span-2"><dt class="text-gray-500">Faena simultánea</dt><dd>{{ $solicitud->faena_simultanea }}</dd></div>
            @endif
            @if ($solicitud->rancho_a_la_gira)
                <div class="sm:col-span-2"><dt class="text-gray-500">Rancho a la gira</dt><dd>{{ $solicitud->rancho_a_la_gira }}</dd></div>
            @endif
            <div class="sm:col-span-2"><dt class="text-gray-500">Declaración de seguridad</dt><dd>{{ $solicitud->declaracion_seguridad_aceptada_at ? 'Aceptada el '.$solicitud->declaracion_seguridad_aceptada_at->format('d-m-Y H:i') : 'Pendiente' }}</dd></div>
        </dl>
    </section>

    @if ($solicitud->autorizada_at || $solicitud->comex_at)
        <section class="bg-white shadow-sm sm:rounded-lg p-6">
            <h3 class="font-medium text-gray-900 mb-4">Autorización y ejecución</h3>
            <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-3 text-sm">
                @if ($solicitud->autorizada_at)
                    <div><dt class="text-gray-500">Autorizada por</dt><dd>{{ $solicitud->autorizadaPor?->name }} el {{ $solicitud->autorizada_at->format('d-m-Y H:i') }}</dd></div>
                    <div><dt class="text-gray-500">Folio Capitanía</dt><dd>{{ $solicitud->folio_capitania ?? 'Sin folio' }}</dd></div>
                    @if ($solicitud->inspeccion_polmar)
                        <div class="sm:col-span-2"><dt class="text-gray-500">Inspección POLMAR</dt><dd>{{ $solicitud->inspeccion_polmar }}</dd></div>
                    @endif
                @endif
                <div><dt class="text-gray-500">COMEX</dt><dd>{{ $solicitud->comex_at?->format('d-m-Y H:i') ?? 'Sin registrar' }}</dd></div>
                <div><dt class="text-gray-500">FINEX</dt><dd>{{ $solicitud->finex_at?->format('d-m-Y H:i') ?? 'Sin registrar' }}</dd></div>
                @if ($solicitud->terminada_at)
                    <div><dt class="text-gray-500">Terminada por el proveedor</dt><dd>{{ $solicitud->terminada_at->format('d-m-Y H:i') }}</dd></div>
                @endif
            </dl>
        </section>
    @endif
</div>
