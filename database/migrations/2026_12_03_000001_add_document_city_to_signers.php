<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contract_signers', function (Blueprint $table) {
            $table->string('document', 40)->nullable()->after('email');
            $table->string('city', 80)->nullable()->after('document');
        });
    }

    public function down(): void
    {
        Schema::table('contract_signers', function (Blueprint $table) {
            $table->dropColumn(['document', 'city']);
        });
    }
};
