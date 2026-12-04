<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contracts', function (Blueprint $table) {
            // Mostrar el modelo 3D a los estudiantes de este contrato (si la prenda tiene modelo)
            $table->boolean('show_3d')->default(true)->after('voting_show_results');
        });
    }

    public function down(): void
    {
        Schema::table('contracts', function (Blueprint $table) {
            $table->dropColumn('show_3d');
        });
    }
};
