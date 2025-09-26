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
        // Demo Tenants Table
        Schema::create('demo_tenants', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('domain')->unique();
            $table->string('tier')->default('enterprise'); // enterprise, professional, standard
            $table->string('status')->default('active'); // active, inactive, suspended
            $table->json('settings')->nullable();
            $table->timestamps();

            $table->index(['status', 'tier']);
        });

        // Demo Users Table
        Schema::create('demo_users', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('demo_tenants')->onDelete('cascade');
            $table->string('name');
            $table->string('email');
            $table->string('status')->default('active'); // active, inactive, suspended
            $table->boolean('two_factor_enabled')->default(false);
            $table->json('authentication_methods')->nullable(); // ['webauthn', 'totp', 'sms', etc.]
            $table->timestamp('last_activity')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
            $table->index(['email', 'tenant_id']);
            $table->index('two_factor_enabled');
            $table->index('last_activity');
        });

        // Demo WebAuthn Keys Table
        Schema::create('demo_web_authn_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('demo_users')->onDelete('cascade');
            $table->string('credential_id')->unique();
            $table->string('name');
            $table->string('type'); // public-key, platform
            $table->json('transports')->nullable(); // ['usb', 'nfc', 'ble', 'internal']
            $table->string('attestation_type')->nullable();
            $table->json('trust_path')->nullable();
            $table->string('aaguid')->nullable();
            $table->text('public_key');
            $table->unsignedBigInteger('counter')->default(0);
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'type']);
            $table->index('last_used_at');
        });

        // Demo Security Events Table
        Schema::create('demo_security_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('demo_tenants')->onDelete('cascade');
            $table->foreignId('user_id')->nullable()->constrained('demo_users')->onDelete('set null');
            $table->string('event_type'); // successful_auth, failed_auth, blocked_login, etc.
            $table->string('description');
            $table->string('ip_address')->nullable();
            $table->text('user_agent')->nullable();
            $table->string('location')->nullable();
            $table->tinyInteger('risk_level')->default(0); // 0-10 scale
            $table->string('status')->default('processed'); // processed, investigating, resolved
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'event_type']);
            $table->index(['user_id', 'created_at']);
            $table->index(['risk_level', 'created_at']);
            $table->index('created_at');
        });

        // Demo Analytics Table
        Schema::create('demo_analytics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained('demo_tenants')->onDelete('cascade');
            $table->date('date');
            $table->unsignedBigInteger('authentications_count')->default(0);
            $table->unsignedBigInteger('successful_authentications')->default(0);
            $table->unsignedBigInteger('failed_authentications')->default(0);
            $table->unsignedInteger('unique_users')->default(0);
            $table->unsignedInteger('new_users')->default(0);
            $table->json('authentication_methods')->nullable(); // method distribution
            $table->json('geographic_distribution')->nullable();
            $table->json('device_types')->nullable();
            $table->json('peak_hours')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'date']);
            $table->index('date');
        });

        // Demo Metrics Table (for demo feature tracking)
        Schema::create('demo_metrics', function (Blueprint $table) {
            $table->id();
            $table->string('feature'); // webauthn, biometric, analytics, etc.
            $table->string('session_id');
            $table->text('user_agent')->nullable();
            $table->string('ip_address')->nullable();
            $table->timestamp('timestamp');

            $table->index(['feature', 'timestamp']);
            $table->index('session_id');
            $table->index('timestamp');
        });

        // Demo Prospects Table (for sales tracking)
        Schema::create('demo_prospects', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email');
            $table->string('company');
            $table->string('title');
            $table->string('phone')->nullable();
            $table->string('company_size'); // 1-50, 51-200, 201-1000, 1000+
            $table->text('use_case');
            $table->string('timeline'); // immediate, 1-3months, 3-6months, 6-12months
            $table->string('preferred_time');
            $table->string('source'); // sales-demo, website, referral, etc.
            $table->string('status')->default('new'); // new, qualified, contacted, demo_scheduled, etc.
            $table->text('notes')->nullable();
            $table->string('assigned_to')->nullable();
            $table->timestamp('follow_up_date')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['assigned_to', 'follow_up_date']);
            $table->index('email');
        });

        // Demo Presentations Table (for sales tracking)
        Schema::create('demo_presentations', function (Blueprint $table) {
            $table->id();
            $table->string('type'); // executive-overview, technical-deep-dive, etc.
            $table->string('session_id');
            $table->text('user_agent')->nullable();
            $table->string('ip_address')->nullable();
            $table->timestamp('timestamp');

            $table->index(['type', 'timestamp']);
            $table->index('session_id');
            $table->index('timestamp');
        });

        // Demo Scenarios Table
        Schema::create('demo_scenarios', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('description');
            $table->string('category'); // authentication, security, compliance, etc.
            $table->tinyInteger('difficulty_level')->default(1); // 1-4 scale
            $table->string('estimated_duration'); // "5 minutes", "15 minutes", etc.
            $table->json('features_demonstrated'); // array of features
            $table->json('prerequisites')->nullable(); // array of prerequisites
            $table->unsignedInteger('order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['category', 'order']);
            $table->index(['is_active', 'order']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('demo_scenarios');
        Schema::dropIfExists('demo_presentations');
        Schema::dropIfExists('demo_prospects');
        Schema::dropIfExists('demo_metrics');
        Schema::dropIfExists('demo_analytics');
        Schema::dropIfExists('demo_security_events');
        Schema::dropIfExists('demo_web_authn_keys');
        Schema::dropIfExists('demo_users');
        Schema::dropIfExists('demo_tenants');
    }
};