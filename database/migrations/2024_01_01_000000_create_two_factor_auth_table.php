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
        Schema::create(config('two-factor.database.table', 'two_factor_auth'), function (Blueprint $table) {
            $table->id();
            $table->morphs('authenticatable');
            $table->string('guard_name')->default('web');

            // Two-factor authentication status
            $table->boolean('enabled')->default(false);
            $table->timestamp('enabled_at')->nullable();
            $table->timestamp('disabled_at')->nullable();

            // Email OTP
            $table->text('email_otp_secret')->nullable();
            $table->timestamp('email_otp_expires_at')->nullable();
            $table->unsignedInteger('email_otp_attempts')->default(0);
            $table->timestamp('email_otp_last_sent_at')->nullable();

            // SMS OTP
            $table->string('phone_number')->nullable();
            $table->text('sms_otp_secret')->nullable();
            $table->timestamp('sms_otp_expires_at')->nullable();
            $table->unsignedInteger('sms_otp_attempts')->default(0);
            $table->timestamp('sms_otp_last_sent_at')->nullable();

            // TOTP (Time-based One-Time Password)
            $table->text('totp_secret')->nullable();
            $table->timestamp('totp_confirmed_at')->nullable();
            $table->json('totp_backup_codes')->nullable();

            // Recovery codes
            $table->json('recovery_codes')->nullable();
            $table->timestamp('recovery_codes_generated_at')->nullable();
            $table->json('used_recovery_codes')->nullable();

            // WebAuthn credentials count (for quick reference)
            $table->unsignedInteger('webauthn_credentials_count')->default(0);

            // Session and device management
            $table->json('trusted_devices')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->string('last_used_method')->nullable();

            // Rate limiting and security
            $table->unsignedInteger('failed_attempts')->default(0);
            $table->timestamp('locked_until')->nullable();
            $table->string('last_ip_address')->nullable();
            $table->text('user_agent')->nullable();

            // Metadata
            $table->json('metadata')->nullable();
            $table->timestamps();

            // Indexes (morphs already creates authenticatable_type, authenticatable_id index)
            $table->index(['guard_name']);
            $table->index(['enabled']);
            $table->index(['phone_number']);
            $table->index(['enabled_at']);
            $table->index(['last_used_at']);
            $table->index(['locked_until']);

            // Unique constraint for one record per authenticatable entity per guard
            $table->unique(['authenticatable_type', 'authenticatable_id', 'guard_name'], 'two_factor_unique_auth_guard');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists(config('two-factor.database.table', 'two_factor_auth'));
    }
};