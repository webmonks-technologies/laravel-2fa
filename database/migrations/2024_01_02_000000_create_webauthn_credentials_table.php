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
        Schema::create(config('two-factor.webauthn.credential_sources_repository.table', 'webauthn_credentials'), function (Blueprint $table) {
            $table->id();
            $table->morphs('authenticatable');
            $table->string('guard_name')->default('web');

            // WebAuthn credential identification
            $table->text('credential_id'); // Base64URL encoded credential ID
            $table->string('credential_type')->default('public-key');
            $table->json('transports')->nullable(); // ['usb', 'nfc', 'ble', 'internal', 'hybrid']

            // Cryptographic data
            $table->text('public_key_credential_source'); // Serialized PublicKeyCredentialSource
            $table->string('attestation_type')->default('none'); // none, self, basic, attca, ecdaa
            $table->json('trust_path')->nullable(); // Attestation trust path
            $table->longText('aaguid')->nullable(); // Authenticator AAGUID

            // User and relying party information
            $table->text('user_handle')->nullable(); // WebAuthn user handle (usually user ID)
            $table->string('relying_party_id');

            // Credential metadata
            $table->string('name')->nullable(); // User-friendly name for the credential
            $table->string('device_type')->nullable(); // 'security_key', 'platform', 'roaming', etc.
            $table->string('device_name')->nullable(); // Device/authenticator name
            $table->json('device_info')->nullable(); // Additional device information

            // Usage tracking
            $table->unsignedBigInteger('signature_counter')->default(0);
            $table->timestamp('last_used_at')->nullable();
            $table->string('last_used_ip')->nullable();
            $table->text('last_used_user_agent')->nullable();
            $table->unsignedInteger('usage_count')->default(0);

            // Security and validation
            $table->boolean('backup_eligible')->default(false);
            $table->boolean('backup_state')->default(false);
            $table->boolean('user_verified')->default(false);
            $table->boolean('is_discoverable')->default(false); // Resident key

            // Status and lifecycle
            $table->boolean('is_active')->default(true);
            $table->timestamp('registered_at');
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->string('revoke_reason')->nullable();

            // Challenge and session data (temporary)
            $table->text('pending_challenge')->nullable();
            $table->timestamp('challenge_expires_at')->nullable();
            $table->json('challenge_options')->nullable();

            // Rate limiting and security
            $table->unsignedInteger('failed_attempts')->default(0);
            $table->timestamp('locked_until')->nullable();

            // Metadata and extensions
            $table->json('client_extensions')->nullable();
            $table->json('authenticator_extensions')->nullable();
            $table->json('metadata')->nullable();

            $table->timestamps();

            // Indexes for performance
            $table->index(['credential_id'], 'webauthn_credential_id_index');
            $table->index(['authenticatable_type', 'authenticatable_id'], 'webauthn_authenticatable_index');
            $table->index(['user_handle'], 'webauthn_user_handle_index');
            $table->index(['relying_party_id'], 'webauthn_rp_id_index');
            $table->index(['is_active'], 'webauthn_active_index');
            $table->index(['last_used_at'], 'webauthn_last_used_index');
            $table->index(['challenge_expires_at'], 'webauthn_challenge_expires_index');
            $table->index(['expires_at'], 'webauthn_expires_index');
            $table->index(['registered_at'], 'webauthn_registered_index');
            $table->index(['aaguid'], 'webauthn_aaguid_index');
            $table->index(['attestation_type'], 'webauthn_attestation_type_index');
            $table->index(['device_type'], 'webauthn_device_type_index');
            $table->index(['backup_eligible'], 'webauthn_backup_eligible_index');
            $table->index(['user_verified'], 'webauthn_user_verified_index');
            $table->index(['is_discoverable'], 'webauthn_discoverable_index');

            // Unique constraints
            $table->unique(['authenticatable_type', 'authenticatable_id', 'credential_id', 'guard_name'], 'webauthn_unique_credential');

            // Foreign key-like constraint using index (for polymorphic relationships)
            $table->index(['guard_name']);
        });

        // Create a separate table for WebAuthn challenges (for better performance and cleanup)
        Schema::create('webauthn_challenges', function (Blueprint $table) {
            $table->id();
            $table->morphs('authenticatable');
            $table->string('guard_name')->default('web');

            // Challenge data
            $table->text('challenge'); // Base64URL encoded challenge
            $table->string('challenge_type')->default('authentication'); // 'registration' or 'authentication'
            $table->json('options'); // PublicKeyCredentialCreationOptions or PublicKeyCredentialRequestOptions

            // Session and tracking
            $table->string('session_id')->nullable();
            $table->string('ip_address')->nullable();
            $table->text('user_agent')->nullable();

            // Timestamps and expiry
            $table->timestamp('created_at');
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();

            // Indexes
            $table->index(['challenge'], 'webauthn_challenge_index');
            $table->index(['authenticatable_type', 'authenticatable_id'], 'webauthn_challenge_auth_index');
            $table->index(['expires_at'], 'webauthn_challenges_expires_index');
            $table->index(['challenge_type'], 'webauthn_challenge_type_index');
            $table->index(['session_id'], 'webauthn_challenge_session_index');
            $table->index(['created_at'], 'webauthn_challenge_created_index');

            // Unique constraint
            $table->unique(['challenge'], 'webauthn_unique_challenge');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('webauthn_challenges');
        Schema::dropIfExists(config('two-factor.webauthn.credential_sources_repository.table', 'webauthn_credentials'));
    }
};