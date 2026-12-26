<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations
     *
     * Add performance indexes for Laravel 2FA v1.2 Enterprise
     */
    public function up(): void
    {
        // Optimize two_factor_auth table
        Schema::table('two_factor_auth', function (Blueprint $table) {
            // Composite indexes for common queries
            $table->index(['enabled', 'enforce_for_api'], 'idx_enabled_api');
            $table->index(['last_challenge_at', 'enabled'], 'idx_last_challenge_enabled');
            $table->index(['last_success_at', 'enabled'], 'idx_last_success_enabled');

            // Analytics and reporting indexes
            $table->index(['challenge_count', 'success_count'], 'idx_challenge_success_stats');
            $table->index(['risk_updated_at', 'enabled'], 'idx_risk_profile');
            $table->index(['consent_at', 'gdpr_consent'], 'idx_gdpr_compliance');

            // Partial indexes for active records
            $table->index(['created_at'], 'idx_created_at');
            $table->index(['updated_at'], 'idx_updated_at');
        });

        // Optimize webauthn_credentials table
        Schema::table('webauthn_credentials', function (Blueprint $table) {
        });

        // Optimize analytics events table
        Schema::table('two_factor_analytics_events', function (Blueprint $table) {
            // Time-series indexes

            // Status and success rate indexes
        });

        // Optimize analytics aggregates table
        Schema::table('two_factor_analytics_aggregates', function (Blueprint $table) {
        });

        // Optimize tenants table
        Schema::table('tenants', function (Blueprint $table) {
            $table->index(['status', 'created_at'], 'idx_tenants_status_created');
        });

        // Optimize tenant usage tracking table
        Schema::table('tenant_usage_tracking', function (Blueprint $table) {
        });

        // Optimize tenant billing events table
        Schema::table('tenant_billing_events', function (Blueprint $table) {
        });

        // Optimize SSO sessions table
        Schema::table('sso_sessions', function (Blueprint $table) {
            $table->index(['user_id', 'provider'], 'idx_sso_user_provider');
            $table->index(['session_id', 'provider'], 'idx_sso_session_provider');
        });

        // Optimize SSO audit logs table
        Schema::table('sso_audit_logs', function (Blueprint $table) {
        });

        // Add covering indexes for common query patterns
        $this->addCoveringIndexes();
    }

    /**
     * Reverse the migrations
     */
    public function down(): void
    {
        // Drop indexes from two_factor_auth table
        Schema::table('two_factor_auth', function (Blueprint $table) {
            $table->dropIndex('idx_enabled_api');
            $table->dropIndex('idx_last_challenge_enabled');
            $table->dropIndex('idx_last_success_enabled');
            $table->dropIndex('idx_challenge_success_stats');
            $table->dropIndex('idx_risk_profile');
            $table->dropIndex('idx_gdpr_compliance');
            $table->dropIndex('idx_created_at');
            $table->dropIndex('idx_updated_at');
        });

        // Drop indexes from webauthn_credentials table
        Schema::table('webauthn_credentials', function (Blueprint $table) {
        });

        // Drop indexes from analytics events table
        Schema::table('two_factor_analytics_events', function (Blueprint $table) {
        });

        // Drop indexes from analytics aggregates table
        Schema::table('two_factor_analytics_aggregates', function (Blueprint $table) {
        });

        // Drop indexes from tenants table
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropIndex('idx_tenants_status_created');
        });

        // Drop indexes from tenant usage tracking table
        Schema::table('tenant_usage_tracking', function (Blueprint $table) {
        });

        // Drop indexes from tenant billing events table
        Schema::table('tenant_billing_events', function (Blueprint $table) {
        });

        // Drop indexes from SSO sessions table
        Schema::table('sso_sessions', function (Blueprint $table) {
            $table->dropIndex('idx_sso_user_provider');
            $table->dropIndex('idx_sso_session_provider');
        });

        // Drop indexes from SSO audit logs table
        Schema::table('sso_audit_logs', function (Blueprint $table) {
        });
    }

    /**
     * Add covering indexes for frequently accessed data
     */
    private function addCoveringIndexes(): void
    {
        // MySQL/PostgreSQL specific covering indexes would go here
        // These provide performance benefits by including additional columns
        // in the index to avoid table lookups

        // Note: Covering indexes syntax varies by database
        // This would need to be implemented with raw SQL for specific databases
    }
};