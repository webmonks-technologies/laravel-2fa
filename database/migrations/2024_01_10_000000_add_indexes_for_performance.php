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
            $table->index(['user_id', 'enabled'], 'idx_user_enabled');
            $table->index(['tenant_id', 'enabled'], 'idx_tenant_enabled');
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
            $table->index(['user_id', 'enabled'], 'idx_webauthn_user_enabled');
            $table->index(['tenant_id', 'enabled'], 'idx_webauthn_tenant_enabled');
            $table->index(['last_used_at', 'enabled'], 'idx_webauthn_last_used');
            $table->index(['created_at', 'enabled'], 'idx_webauthn_created_enabled');
        });

        // Optimize analytics events table
        Schema::table('two_factor_analytics_events', function (Blueprint $table) {
            // Time-series indexes
            $table->index(['event_date', 'event_type'], 'idx_analytics_date_type');
            $table->index(['tenant_id', 'event_date'], 'idx_analytics_tenant_date');
            $table->index(['user_id', 'event_date'], 'idx_analytics_user_date');
            $table->index(['method', 'event_date'], 'idx_analytics_method_date');

            // Status and success rate indexes
            $table->index(['status', 'event_date'], 'idx_analytics_status_date');
            $table->index(['ip_address', 'event_date'], 'idx_analytics_ip_date');
        });

        // Optimize analytics aggregates table
        Schema::table('two_factor_analytics_aggregates', function (Blueprint $table) {
            $table->index(['date', 'metric_type'], 'idx_aggregates_date_metric');
            $table->index(['tenant_id', 'date'], 'idx_aggregates_tenant_date');
            $table->index(['metric_type', 'date'], 'idx_aggregates_metric_date');
            $table->index(['date', 'dimension_value'], 'idx_aggregates_date_dimension');
        });

        // Optimize tenants table
        Schema::table('tenants', function (Blueprint $table) {
            $table->index(['status', 'created_at'], 'idx_tenants_status_created');
            $table->index(['subscription_tier', 'status'], 'idx_tenants_tier_status');
            $table->index(['trial_ends_at', 'status'], 'idx_tenants_trial_status');
        });

        // Optimize tenant usage tracking table
        Schema::table('tenant_usage_tracking', function (Blueprint $table) {
            $table->index(['tenant_id', 'date'], 'idx_usage_tenant_date');
            $table->index(['date', 'metric_name'], 'idx_usage_date_metric');
            $table->index(['tenant_id', 'metric_name', 'date'], 'idx_usage_tenant_metric_date');
        });

        // Optimize tenant billing events table
        Schema::table('tenant_billing_events', function (Blueprint $table) {
            $table->index(['tenant_id', 'event_date'], 'idx_billing_tenant_date');
            $table->index(['event_type', 'event_date'], 'idx_billing_type_date');
            $table->index(['status', 'event_date'], 'idx_billing_status_date');
            $table->index(['tenant_id', 'event_type', 'event_date'], 'idx_billing_tenant_type_date');
        });

        // Optimize SSO sessions table
        Schema::table('sso_sessions', function (Blueprint $table) {
            $table->index(['provider', 'expires_at'], 'idx_sso_provider_expires');
            $table->index(['user_id', 'provider'], 'idx_sso_user_provider');
            $table->index(['session_id', 'provider'], 'idx_sso_session_provider');
            $table->index(['tenant_id', 'provider'], 'idx_sso_tenant_provider');
        });

        // Optimize SSO audit logs table
        Schema::table('sso_audit_logs', function (Blueprint $table) {
            $table->index(['event_date', 'event_type'], 'idx_sso_audit_date_type');
            $table->index(['user_id', 'event_date'], 'idx_sso_audit_user_date');
            $table->index(['tenant_id', 'event_date'], 'idx_sso_audit_tenant_date');
            $table->index(['provider', 'event_date'], 'idx_sso_audit_provider_date');
            $table->index(['status', 'event_date'], 'idx_sso_audit_status_date');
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
            $table->dropIndex('idx_user_enabled');
            $table->dropIndex('idx_tenant_enabled');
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
            $table->dropIndex('idx_webauthn_user_enabled');
            $table->dropIndex('idx_webauthn_tenant_enabled');
            $table->dropIndex('idx_webauthn_last_used');
            $table->dropIndex('idx_webauthn_created_enabled');
        });

        // Drop indexes from analytics events table
        Schema::table('two_factor_analytics_events', function (Blueprint $table) {
            $table->dropIndex('idx_analytics_date_type');
            $table->dropIndex('idx_analytics_tenant_date');
            $table->dropIndex('idx_analytics_user_date');
            $table->dropIndex('idx_analytics_method_date');
            $table->dropIndex('idx_analytics_status_date');
            $table->dropIndex('idx_analytics_ip_date');
        });

        // Drop indexes from analytics aggregates table
        Schema::table('two_factor_analytics_aggregates', function (Blueprint $table) {
            $table->dropIndex('idx_aggregates_date_metric');
            $table->dropIndex('idx_aggregates_tenant_date');
            $table->dropIndex('idx_aggregates_metric_date');
            $table->dropIndex('idx_aggregates_date_dimension');
        });

        // Drop indexes from tenants table
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropIndex('idx_tenants_status_created');
            $table->dropIndex('idx_tenants_tier_status');
            $table->dropIndex('idx_tenants_trial_status');
        });

        // Drop indexes from tenant usage tracking table
        Schema::table('tenant_usage_tracking', function (Blueprint $table) {
            $table->dropIndex('idx_usage_tenant_date');
            $table->dropIndex('idx_usage_date_metric');
            $table->dropIndex('idx_usage_tenant_metric_date');
        });

        // Drop indexes from tenant billing events table
        Schema::table('tenant_billing_events', function (Blueprint $table) {
            $table->dropIndex('idx_billing_tenant_date');
            $table->dropIndex('idx_billing_type_date');
            $table->dropIndex('idx_billing_status_date');
            $table->dropIndex('idx_billing_tenant_type_date');
        });

        // Drop indexes from SSO sessions table
        Schema::table('sso_sessions', function (Blueprint $table) {
            $table->dropIndex('idx_sso_provider_expires');
            $table->dropIndex('idx_sso_user_provider');
            $table->dropIndex('idx_sso_session_provider');
            $table->dropIndex('idx_sso_tenant_provider');
        });

        // Drop indexes from SSO audit logs table
        Schema::table('sso_audit_logs', function (Blueprint $table) {
            $table->dropIndex('idx_sso_audit_date_type');
            $table->dropIndex('idx_sso_audit_user_date');
            $table->dropIndex('idx_sso_audit_tenant_date');
            $table->dropIndex('idx_sso_audit_provider_date');
            $table->dropIndex('idx_sso_audit_status_date');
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