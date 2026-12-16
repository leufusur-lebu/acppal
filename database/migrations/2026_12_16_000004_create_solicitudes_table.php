<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Campos del formulario "Anexo A: Autorización para faena de combustible"
        Schema::create('solicitudes', function (Blueprint $table) {
            $table->id();
            $table->string('estado')->default('borrador')->index();
            $table->foreignId('embarcacion_id')->constrained('embarcaciones');
            $table->foreignId('persona_id')->constrained('personas'); // quien solicita
            $table->string('calidad_solicitante'); // armador o capitán
            $table->foreignId('proveedor_id')->constrained('proveedores');

            $table->string('sitio'); // texto libre: el puerto aún no define sitios
            $table->unsignedTinyInteger('posicion_abarloada'); // 1 a 3 (punto 8)
            $table->unsignedInteger('cantidad_litros');
            $table->string('tipo_combustible');
            $table->dateTime('inicio_programado');
            $table->dateTime('termino_programado');

            $table->text('faena_simultanea')->nullable(); // tipo de carga y bodega
            $table->boolean('vigilancia_especial')->default(false);
            $table->text('vigilancia_motivo')->nullable();
            $table->text('rancho_a_la_gira')->nullable();
            $table->string('responsable_vigilancia'); // C.3
            $table->timestamp('declaracion_seguridad_aceptada_at')->nullable(); // recuadro del Anexo A

            // Decisión de la Capitanía
            $table->string('folio_capitania')->nullable();
            $table->foreignId('autorizada_por_id')->nullable()->constrained('users');
            $table->timestamp('autorizada_at')->nullable();
            $table->text('inspeccion_polmar')->nullable();

            // Ejecución
            $table->timestamp('comex_at')->nullable();
            $table->timestamp('finex_at')->nullable();
            $table->string('aviso_canal')->nullable(); // VHF 16 o teléfono
            $table->timestamp('terminada_at')->nullable();

            $table->timestamp('enviada_at')->nullable();
            $table->timestamps();
        });

        Schema::create('solicitud_historial', function (Blueprint $table) {
            $table->id();
            $table->foreignId('solicitud_id')->constrained('solicitudes')->cascadeOnDelete();
            // Quien hizo el cambio: un usuario con cuenta o una persona desde el portal
            $table->foreignId('user_id')->nullable()->constrained('users');
            $table->foreignId('persona_id')->nullable()->constrained('personas');
            $table->string('estado_anterior')->nullable();
            $table->string('estado_nuevo');
            $table->text('motivo')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('solicitud_historial');
        Schema::dropIfExists('solicitudes');
    }
};
