<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('non_samd_consent_at')->nullable()->after('daily_protein_target');
            $table->timestamp('pdp_consent_at')->nullable()->after('non_samd_consent_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['non_samd_consent_at', 'pdp_consent_at']);
        });
    }
};
