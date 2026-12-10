<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contracts', function (Blueprint $table) {
            // Permitir que el acudiente firme desde el portal del estudiante (se puede abrir/cerrar)
            $table->boolean('student_portal_sign')->default(false)->after('join_open');
        });
    }

    public function down(): void
    {
        Schema::table('contracts', function (Blueprint $table) {
            $table->dropColumn('student_portal_sign');
        });
    }
};
