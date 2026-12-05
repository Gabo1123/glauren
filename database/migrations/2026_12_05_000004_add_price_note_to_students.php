<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            // Motivo del ajuste de precio (p. ej. "bordado extra"); se le muestra al alumno
            $table->string('price_note', 200)->nullable()->after('amount_paid');
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->dropColumn('price_note');
        });
    }
};
