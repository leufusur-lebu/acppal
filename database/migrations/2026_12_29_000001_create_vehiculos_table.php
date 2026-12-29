<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Cada proveedor ingresa sus patentes; sirven para entrar cuando la Administración las aprueba
        Schema::create('vehiculos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proveedor_id')->constrained('proveedores')->cascadeOnDelete();
            $table->string('patente', 6);
            $table->string('contacto')->nullable(); // quién pidió el enrolamiento
            $table->timestamp('aprobado_at')->nullable(); // null = pendiente
            $table->foreignId('aprobado_por_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            // Dos empresas pueden pedir la misma patente, pero solo una queda aprobada (ver Vehiculo::aprobar)
            $table->unique(['proveedor_id', 'patente']);
            $table->index('patente');
        });

        Schema::table('solicitud_historial', function (Blueprint $table) {
            // Se copia la patente para conservar el registro aunque el vehículo se retire después
            $table->string('patente', 6)->nullable()->after('persona_id');
        });
    }

    public function down(): void
    {
        Schema::table('solicitud_historial', function (Blueprint $table) {
            $table->dropColumn('patente');
        });
        Schema::dropIfExists('vehiculos');
    }
};
