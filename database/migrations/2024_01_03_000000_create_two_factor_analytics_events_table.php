<?php

declare(strict_types=1);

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
        Schema::create('two_factor_analytics_events', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable()->index();
            $table->string('user_type')->nullable()->index();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('guard_name')->default('web')->index();
            $table->string('event_type')->index(); // 'auth_attempt', 'auth_success', 'auth_failure', 'method_enabled', 'method_disabled', etc.
            $table->string('auth_method')->nullable()->index(); // 'email_otp', 'sms_otp', 'totp', 'webauthn', 'recovery_code'
            $table->string('provider')->nullable()->index(); // 'twilio', 'vonage', 'aws_sns', etc.
            $table->boolean('success')->default(false)->index();
            $table->string('failure_reason')->nullable();
            $table->string('ip_address', 45)->nullable()->index();
            $table->string('country_code', 2)->nullable()->index();
            $table->string('city')->nullable();
            $table->decimal('latitude', 10, 8)->nullable();
            $table->decimal('longitude', 11, 8)->nullable();
            $table->text('user_agent')->nullable();
            $table->string('device_type')->nullable()->index(); // 'desktop', 'mobile', 'tablet'
            $table->string('browser')->nullable();
            $table->string('os')->nullable();
            $table->integer('attempt_count')->default(1);
            $table->integer('duration_ms')->nullable(); // Time taken for operation
            $table->json('metadata')->nullable(); // Additional event-specific data
            $table->json('security_context')->nullable(); // Risk score, device fingerprint, etc.
            $table->timestamp('created_at')->index();

            // Indexes for analytics queries
            $table->index(['event_type', 'created_at']);
            $table->index(['auth_method', 'created_at']);
            $table->index(['success', 'created_at']);
            $table->index(['tenant_id', 'created_at']);
            $table->index(['ip_address', 'created_at']);
            $table->index(['country_code', 'created_at']);
            $table->index(['user_id', 'event_type', 'created_at']);

            // Composite index for dashboard queries
            $table->index(['tenant_id', 'event_type', 'auth_method', 'created_at'], 'analytics_dashboard_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('two_factor_analytics_events');
    }
};