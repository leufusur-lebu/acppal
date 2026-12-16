<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('rol')->default('armador')->after('email');
            $table->string('rut', 12)->nullable()->after('rol');
            $table->string('telefono')->nullable()->after('rut');
            // Solo para usuarios con rol proveedor: empresa a la que pertenecen
            $table->foreignId('proveedor_id')->nullable()->after('telefono')->constrained('proveedores')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('proveedor_id');
            $table->dropColumn(['rol', 'rut', 'telefono']);
        });
    }
};
