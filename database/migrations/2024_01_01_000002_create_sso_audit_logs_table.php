<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('sso_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->string('event_type', 100)->index();
            $table->timestamp('timestamp')->index();
            $table->json('data');
            $table->string('checksum', 64)->index();
            $table->timestamps();

            // Indexes for querying and performance
            $table->index(['event_type', 'timestamp']);
            $table->index(['timestamp', 'event_type']);
            $table->index('checksum'); // For integrity verification

            // Composite indexes for common queries
            $table->index(['event_type', 'created_at']);
        });

        // Add indexes for JSON data queries if using MySQL 5.7+ or PostgreSQL
        if (config('database.default') === 'mysql') {
            Schema::table('sso_audit_logs', function (Blueprint $table) {
                $table->index([
                    DB::raw("(CAST(JSON_EXTRACT(data, '$.provider') AS CHAR(50)))")
                ], 'sso_audit_logs_provider_index');

                $table->index([
                    DB::raw("(CAST(JSON_EXTRACT(data, '$.user_id') AS UNSIGNED))")
                ], 'sso_audit_logs_user_id_index');

                $table->index([
                    DB::raw("(CAST(JSON_EXTRACT(data, '$.ip_address') AS CHAR(45)))")
                ], 'sso_audit_logs_ip_address_index');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sso_audit_logs');
    }
};