<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('embarcaciones', function (Blueprint $table) {
            $table->id();
            $table->string('nombre');
            $table->string('senal_llamada')->nullable();
            $table->string('matricula')->unique();
            $table->foreignId('armador_id')->constrained('users');
            $table->timestamps();
        });

        // Capitanes o patrones asignados a cada embarcación
        Schema::create('capitan_embarcacion', function (Blueprint $table) {
            $table->foreignId('embarcacion_id')->constrained('embarcaciones')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->primary(['embarcacion_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('capitan_embarcacion');
        Schema::dropIfExists('embarcaciones');
    }
};
