<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('proveedores', function (Blueprint $table) {
            $table->id();
            $table->string('razon_social');
            $table->string('rut', 12)->unique();
            $table->string('telefono')->nullable();
            // Autorización SEC para transporte de combustibles líquidos (resolución 12.600, A.2 y B.1)
            $table->string('sec_numero')->nullable();
            $table->date('sec_vence')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('proveedores');
    }
};
