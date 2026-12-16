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
        Schema::table('pagos', function (Blueprint $table) {
            $table->date('fecha_pago')->nullable()->after('lead_id');
        });

        // Copiar updated_at a fecha_pago para los registros existentes
        DB::table('pagos')->update([
            'fecha_pago' => DB::raw('CAST(updated_at AS DATE)')
        ]);

        // Cambiar la columna a NOT NULL
        Schema::table('pagos', function (Blueprint $table) {
            $table->date('fecha_pago')->nullable(false)->change();
        });

    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('pagos', function (Blueprint $table) {
            $table->dropColumn('fecha_pago');
        });
    }
};
