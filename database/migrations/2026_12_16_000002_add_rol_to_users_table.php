<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Solo Capitanía, Administración y proveedores tienen cuenta
            $table->string('rol')->default('administracion')->after('email');
            // Solo para usuarios con rol proveedor: empresa a la que pertenecen
            $table->foreignId('proveedor_id')->nullable()->after('rol')->constrained('proveedores')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('proveedor_id');
            $table->dropColumn('rol');
        });
    }
};
