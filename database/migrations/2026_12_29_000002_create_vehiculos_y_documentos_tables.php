<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('proveedores', function (Blueprint $table) {
            // Representante de la empresa, cuando el proveedor se registra por su cuenta
            $table->string('representante_rut', 12)->nullable()->after('telefono');
            $table->string('representante_nombres')->nullable()->after('representante_rut');
            $table->string('representante_apellidos')->nullable()->after('representante_nombres');
            $table->boolean('autorregistrado')->default(false)->after('representante_apellidos');
        });

        // Una versión previa de esta tabla, que no llegó a publicarse, existe en instalaciones de prueba
        Schema::dropIfExists('vehiculos');

        Schema::create('vehiculos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proveedor_id')->constrained('proveedores')->cascadeOnDelete();
            $table->string('patente', 6)->index();
            $table->string('estado')->default('pendiente')->index();
            $table->text('motivo_rechazo')->nullable();
            $table->timestamp('revisado_at')->nullable();
            $table->foreignId('revisado_por_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            // Dos empresas pueden ingresar la misma patente, pero solo una queda aprobada (ver Vehiculo::aprobar)
            $table->unique(['proveedor_id', 'patente']);
        });

        // Documentos que la Administración verifica antes del ingreso del camión (resolución 12.600, A.2)
        Schema::create('vehiculo_documentos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehiculo_id')->constrained('vehiculos')->cascadeOnDelete();
            $table->string('tipo');
            $table->string('numero', 50)->nullable();
            $table->date('vence');
            $table->string('ruta');
            $table->timestamps();
            $table->unique(['vehiculo_id', 'tipo']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehiculo_documentos');
        Schema::dropIfExists('vehiculos');
        Schema::table('proveedores', function (Blueprint $table) {
            $table->dropColumn(['representante_rut', 'representante_nombres', 'representante_apellidos', 'autorregistrado']);
        });
    }
};
