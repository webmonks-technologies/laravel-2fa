<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add recovery code bookkeeping columns.
     *
     * Stored codes are left as they are: the TwoFactorAuth model reads them as a flat encrypted list.
     */
    public function up(): void
    {
        Schema::table('two_factor_auth', function (Blueprint $table) {
            $table->unsignedTinyInteger('recovery_codes_remaining')->default(0)
                ->comment('Number of unused recovery codes');
            $table->json('recovery_code_usage_log')->nullable()
                ->comment('Log of recovery code usage for audit');
        });
    }

    public function down(): void
    {
        Schema::table('two_factor_auth', function (Blueprint $table) {
            $table->dropColumn(['recovery_codes_remaining', 'recovery_code_usage_log']);
        });
    }
};
