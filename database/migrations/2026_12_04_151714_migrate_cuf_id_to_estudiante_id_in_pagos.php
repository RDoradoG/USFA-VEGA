<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. Crear nueva columna
        Schema::table('pagos', function (Blueprint $table) {
            $table->renameColumn('cuf_id', 'idPersona');
            $table->foreignId('lead_id')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('pagos', function (Blueprint $table) {
            $table->renameColumn('idPersona', 'cuf_id');
            $table->foreignId('lead_id')->nullable(false)->change();
        });

    }
};
