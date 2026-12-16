<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Armadores y capitanes: sin cuenta, identificados por RUT
        Schema::create('personas', function (Blueprint $table) {
            $table->id();
            $table->string('rut', 12)->unique();
            $table->string('nombre');
            $table->string('telefono')->nullable();
            $table->string('email')->nullable();
            $table->timestamps();
        });

        // El control se lleva por número de matrícula
        Schema::create('embarcaciones', function (Blueprint $table) {
            $table->id();
            $table->string('matricula')->unique();
            $table->string('nombre');
            $table->string('senal_llamada')->nullable();
            $table->timestamps();
        });

        // Calidad (armador o capitán) con que cada RUT se vincula a una matrícula
        Schema::create('embarcacion_persona', function (Blueprint $table) {
            $table->foreignId('embarcacion_id')->constrained('embarcaciones')->cascadeOnDelete();
            $table->foreignId('persona_id')->constrained('personas')->cascadeOnDelete();
            $table->string('calidad');
            $table->timestamps();
            $table->primary(['embarcacion_id', 'persona_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('embarcacion_persona');
        Schema::dropIfExists('embarcaciones');
        Schema::dropIfExists('personas');
    }
};
