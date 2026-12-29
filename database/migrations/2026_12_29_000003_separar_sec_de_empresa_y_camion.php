<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Inscripción SEC de la empresa que transporta. La de cada camión va en vehiculo_documentos.
        Schema::create('inscripciones_sec', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proveedor_id')->constrained('proveedores')->cascadeOnDelete();
            $table->string('numero', 50);
            $table->date('vence')->nullable(); // null = declarada sin fecha de vencimiento
            $table->string('ruta');
            $table->string('estado')->default('pendiente')->index();
            $table->text('motivo_rechazo')->nullable();
            $table->timestamp('revisado_at')->nullable();
            $table->foreignId('revisado_por_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('proveedores', function (Blueprint $table) {
            $table->boolean('sec_sin_vencimiento')->default(false)->after('sec_vence');
        });

        Schema::table('vehiculo_documentos', function (Blueprint $table) {
            $table->date('vence')->nullable()->change();
        });

        // Camión que el proveedor enviará a la faena. La patente se copia para conservarla en el registro.
        Schema::table('solicitudes', function (Blueprint $table) {
            $table->foreignId('vehiculo_id')->nullable()->after('proveedor_id')->constrained('vehiculos')->nullOnDelete();
            $table->string('vehiculo_patente', 6)->nullable()->after('vehiculo_id');
        });
    }

    public function down(): void
    {
        Schema::table('solicitudes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('vehiculo_id');
            $table->dropColumn('vehiculo_patente');
        });
        Schema::table('proveedores', function (Blueprint $table) {
            $table->dropColumn('sec_sin_vencimiento');
        });
        Schema::dropIfExists('inscripciones_sec');
    }
};
