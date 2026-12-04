<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            // Cuánto se ha recibido de este alumno (permite abonos parciales 50/50)
            $table->decimal('amount_paid', 12, 2)->nullable()->after('amount');
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->dropColumn('amount_paid');
        });
    }
};
