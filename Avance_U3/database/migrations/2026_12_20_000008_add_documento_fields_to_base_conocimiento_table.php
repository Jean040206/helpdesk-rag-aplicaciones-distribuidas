<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('base_conocimiento', function (Blueprint $table) {
            $table->string('archivo_original', 255)->nullable()->after('activo');
            $table->string('archivo_ruta', 255)->nullable()->after('archivo_original');
            $table->char('archivo_hash', 64)->nullable()->after('archivo_ruta');
            $table->string('archivo_mime', 100)->nullable()->after('archivo_hash');
            $table->unsignedInteger('archivo_tamano')->nullable()->after('archivo_mime');
            $table->string('documento_grupo', 64)->nullable()->after('archivo_tamano');

            $table->index('documento_grupo', 'idx_kb_documento_grupo');
        });
    }

    public function down(): void
    {
        Schema::table('base_conocimiento', function (Blueprint $table) {
            $table->dropIndex('idx_kb_documento_grupo');
            $table->dropColumn([
                'archivo_original',
                'archivo_ruta',
                'archivo_hash',
                'archivo_mime',
                'archivo_tamano',
                'documento_grupo',
            ]);
        });
    }
};
