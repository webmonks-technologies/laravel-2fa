<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations for Laravel 2FA v1.2 upgrade
     *
     * Adds new columns for enhanced features while maintaining backward compatibility
     */
    public function up(): void
    {
        Schema::table('two_factor_auth', function (Blueprint $table) {
            // Enterprise SSO integration
            $table->json('sso_config')->nullable()->after('updated_at')
                ->comment('SSO provider configuration (SAML, OAuth, LDAP)');

            // Advanced analytics and audit
            $table->timestamp('last_challenge_at')->nullable()->after('sso_config')
                ->comment('Last time 2FA challenge was presented');
            $table->timestamp('last_success_at')->nullable()->after('last_challenge_at')
                ->comment('Last successful 2FA verification');
            $table->unsignedInteger('challenge_count')->default(0)->after('last_success_at')
                ->comment('Total number of 2FA challenges');
            $table->unsignedInteger('success_count')->default(0)->after('challenge_count')
                ->comment('Total number of successful verifications');

            // Enhanced security features
            $table->json('trusted_devices')->nullable()->after('success_count')
                ->comment('List of trusted device fingerprints');
            $table->json('security_preferences')->nullable()->after('trusted_devices')
                ->comment('User security preferences and settings');
            $table->string('backup_method')->nullable()->after('security_preferences')
                ->comment('Preferred backup 2FA method');

            // Multi-tenant support enhancements
            $table->json('tenant_permissions')->nullable()->after('backup_method')
                ->comment('Tenant-specific 2FA permissions and restrictions');
            $table->boolean('enforce_for_api')->default(false)->after('tenant_permissions')
                ->comment('Enforce 2FA for API access');

            // Risk-based authentication
            $table->json('risk_profile')->nullable()->after('enforce_for_api')
                ->comment('Risk assessment data for adaptive authentication');
            $table->timestamp('risk_updated_at')->nullable()->after('risk_profile')
                ->comment('Last risk profile update timestamp');

            // Compliance and reporting
            $table->json('compliance_data')->nullable()->after('risk_updated_at')
                ->comment('Compliance-related metadata');
            $table->boolean('gdpr_consent')->default(false)->after('compliance_data')
                ->comment('GDPR consent for data processing');
            $table->timestamp('consent_at')->nullable()->after('gdpr_consent')
                ->comment('GDPR consent timestamp');
        });
    }

    /**
     * Reverse the migrations
     */
    public function down(): void
    {
        Schema::table('two_factor_auth', function (Blueprint $table) {
            $table->dropColumn([
                'sso_config',
                'last_challenge_at',
                'last_success_at',
                'challenge_count',
                'success_count',
                'trusted_devices',
                'security_preferences',
                'backup_method',
                'tenant_permissions',
                'enforce_for_api',
                'risk_profile',
                'risk_updated_at',
                'compliance_data',
                'gdpr_consent',
                'consent_at',
            ]);
        });
    }
};