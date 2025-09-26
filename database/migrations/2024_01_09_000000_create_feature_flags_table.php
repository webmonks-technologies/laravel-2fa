<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations
     *
     * Create feature flags table for enterprise feature management
     */
    public function up(): void
    {
        Schema::create('feature_flags', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique()->comment('Unique feature flag identifier');
            $table->string('name')->comment('Human-readable feature name');
            $table->text('description')->nullable()->comment('Feature description and purpose');
            $table->boolean('enabled')->default(false)->comment('Global feature enable/disable');
            $table->json('conditions')->nullable()->comment('Conditional activation rules');
            $table->json('variants')->nullable()->comment('A/B testing variants');
            $table->unsignedInteger('rollout_percentage')->default(0)->comment('Gradual rollout percentage (0-100)');
            $table->json('target_users')->nullable()->comment('Specific users or groups to target');
            $table->json('target_tenants')->nullable()->comment('Specific tenants to target');
            $table->string('environment')->default('production')->comment('Target environment');
            $table->timestamp('starts_at')->nullable()->comment('Feature activation start time');
            $table->timestamp('ends_at')->nullable()->comment('Feature deactivation time');
            $table->unsignedBigInteger('created_by')->nullable()->comment('User who created the flag');
            $table->unsignedBigInteger('updated_by')->nullable()->comment('User who last updated the flag');
            $table->timestamps();

            // Indexes for performance
            $table->index(['enabled', 'environment']);
            $table->index(['starts_at', 'ends_at']);
            $table->index('rollout_percentage');
        });

        // Insert default feature flags for Laravel 2FA v1.2
        $this->insertDefaultFeatureFlags();
    }

    /**
     * Reverse the migrations
     */
    public function down(): void
    {
        Schema::dropIfExists('feature_flags');
    }

    /**
     * Insert default feature flags for Laravel 2FA Enterprise v1.2
     */
    private function insertDefaultFeatureFlags(): void
    {
        $defaultFlags = [
            [
                'key' => 'enterprise_sso',
                'name' => 'Enterprise SSO Integration',
                'description' => 'Enable SAML, OAuth, and LDAP single sign-on integration',
                'enabled' => true,
                'rollout_percentage' => 100,
                'environment' => 'production',
            ],
            [
                'key' => 'advanced_analytics',
                'name' => 'Advanced Analytics Dashboard',
                'description' => 'Enhanced analytics and reporting capabilities',
                'enabled' => true,
                'rollout_percentage' => 100,
                'environment' => 'production',
            ],
            [
                'key' => 'risk_based_auth',
                'name' => 'Risk-Based Authentication',
                'description' => 'Adaptive authentication based on risk assessment',
                'enabled' => false,
                'rollout_percentage' => 0,
                'environment' => 'production',
                'conditions' => json_encode([
                    'min_version' => '1.2.0',
                    'requires_enterprise_license' => true,
                ]),
            ],
            [
                'key' => 'biometric_webauthn',
                'name' => 'Enhanced Biometric WebAuthn',
                'description' => 'Advanced biometric authentication with WebAuthn',
                'enabled' => true,
                'rollout_percentage' => 80,
                'environment' => 'production',
            ],
            [
                'key' => 'multi_tenant_isolation',
                'name' => 'Enhanced Multi-Tenant Isolation',
                'description' => 'Advanced tenant isolation and security features',
                'enabled' => true,
                'rollout_percentage' => 100,
                'environment' => 'production',
            ],
            [
                'key' => 'compliance_reporting',
                'name' => 'Compliance Reporting',
                'description' => 'GDPR, HIPAA, and SOC2 compliance reporting',
                'enabled' => true,
                'rollout_percentage' => 100,
                'environment' => 'production',
            ],
            [
                'key' => 'api_2fa_enforcement',
                'name' => 'API 2FA Enforcement',
                'description' => 'Enforce 2FA for API access and integrations',
                'enabled' => false,
                'rollout_percentage' => 25,
                'environment' => 'production',
            ],
            [
                'key' => 'trusted_device_management',
                'name' => 'Trusted Device Management',
                'description' => 'Allow users to manage trusted devices',
                'enabled' => true,
                'rollout_percentage' => 100,
                'environment' => 'production',
            ],
            [
                'key' => 'backup_method_selection',
                'name' => 'Backup Method Selection',
                'description' => 'Allow users to select preferred backup 2FA methods',
                'enabled' => true,
                'rollout_percentage' => 100,
                'environment' => 'production',
            ],
            [
                'key' => 'emergency_bypass',
                'name' => 'Emergency Bypass Codes',
                'description' => 'One-time emergency bypass codes for critical situations',
                'enabled' => false,
                'rollout_percentage' => 0,
                'environment' => 'production',
                'conditions' => json_encode([
                    'requires_admin_approval' => true,
                    'audit_required' => true,
                ]),
            ],
            [
                'key' => 'push_notifications',
                'name' => 'Push Notification 2FA',
                'description' => 'Mobile push notifications for 2FA verification',
                'enabled' => false,
                'rollout_percentage' => 10,
                'environment' => 'production',
                'variants' => json_encode([
                    'firebase' => ['weight' => 80],
                    'apns' => ['weight' => 20],
                ]),
            ],
            [
                'key' => 'session_management',
                'name' => 'Advanced Session Management',
                'description' => 'Enhanced session security and management',
                'enabled' => true,
                'rollout_percentage' => 100,
                'environment' => 'production',
            ],
        ];

        foreach ($defaultFlags as $flag) {
            $flag['created_at'] = now();
            $flag['updated_at'] = now();

            DB::table('feature_flags')->insert($flag);
        }
    }
};