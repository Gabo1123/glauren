<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contract_signers', function (Blueprint $table) {
            // Firmante creado desde el portal del estudiante (acudiente de ese alumno)
            $table->unsignedBigInteger('student_id')->nullable()->after('contract_id');
            $table->index('student_id');
        });
    }

    public function down(): void
    {
        Schema::table('contract_signers', function (Blueprint $table) {
            $table->dropIndex(['student_id']);
            $table->dropColumn('student_id');
        });
    }
};
