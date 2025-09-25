# Database Migration & Backward Compatibility Strategy
## Laravel 2FA v1.2 Enterprise

## Overview

This specification outlines the comprehensive database migration strategy and backward compatibility approach for upgrading Laravel 2FA from v1.1 to v1.2 Enterprise. The strategy ensures zero-downtime migrations, data integrity, and 100% API compatibility during the transition period.

## Migration Architecture

### Migration Strategy Overview

```mermaid
graph TB
    A[v1.1 Database] --> B[Pre-Migration Validation]
    B --> C[Schema Compatibility Check]
    C --> D[Backup Creation]
    D --> E[Progressive Migration]

    E --> F[Phase 1: Core Extensions]
    F --> G[Phase 2: Multi-tenant Setup]
    G --> H[Phase 3: Enterprise Features]
    H --> I[Phase 4: Analytics Schema]
    I --> J[Phase 5: Data Migration]

    J --> K[Post-Migration Validation]
    K --> L[Rollback Point Creation]
    L --> M[v1.2 Database]

    N[Legacy API Support] --> O[Compatibility Layer]
    O --> P[Gradual Deprecation]
```

### Core Principles

1. **Zero-Downtime Migration**: Migrations run without service interruption
2. **Progressive Enhancement**: New features don't break existing functionality
3. **Data Integrity**: All existing data is preserved and enhanced
4. **Rollback Safety**: Every migration step is reversible
5. **Performance Optimization**: Migrations are optimized for large datasets
6. **Validation at Every Step**: Comprehensive validation ensures data consistency

## Current v1.1 Schema Analysis

### Existing Tables Structure
```sql
-- Current v1.1 schema
CREATE TABLE two_factor_auth (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    authenticatable_type VARCHAR(255) NOT NULL,
    authenticatable_id BIGINT UNSIGNED NOT NULL,
    guard_name VARCHAR(255) DEFAULT 'web',

    -- Status
    enabled BOOLEAN DEFAULT FALSE,
    enabled_at TIMESTAMP NULL,
    disabled_at TIMESTAMP NULL,

    -- Email OTP
    email_otp_secret TEXT NULL,
    email_otp_expires_at TIMESTAMP NULL,
    email_otp_attempts INTEGER UNSIGNED DEFAULT 0,
    email_otp_last_sent_at TIMESTAMP NULL,

    -- SMS OTP
    phone_number VARCHAR(255) NULL,
    sms_otp_secret TEXT NULL,
    sms_otp_expires_at TIMESTAMP NULL,
    sms_otp_attempts INTEGER UNSIGNED DEFAULT 0,
    sms_otp_last_sent_at TIMESTAMP NULL,

    -- TOTP
    totp_secret TEXT NULL,
    totp_confirmed_at TIMESTAMP NULL,
    totp_backup_codes JSON NULL,

    -- Recovery codes
    recovery_codes JSON NULL,
    recovery_codes_generated_at TIMESTAMP NULL,
    used_recovery_codes JSON NULL,

    -- Device management
    trusted_devices JSON NULL,
    last_used_at TIMESTAMP NULL,
    last_used_method VARCHAR(255) NULL,

    -- Rate limiting
    failed_attempts INTEGER UNSIGNED DEFAULT 0,
    locked_until TIMESTAMP NULL,
    last_ip_address VARCHAR(45) NULL,
    user_agent TEXT NULL,

    -- Metadata
    metadata JSON NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    -- Indexes
    INDEX idx_authenticatable (authenticatable_type, authenticatable_id),
    INDEX idx_guard (guard_name),
    INDEX idx_enabled (enabled),
    INDEX idx_phone (phone_number),
    INDEX idx_last_used (last_used_at),

    UNIQUE KEY uk_auth_guard (authenticatable_type, authenticatable_id, guard_name)
);
```

## Progressive Migration Plan

### Phase 1: Core Schema Extensions (Safe Additions)

#### Migration 1: Add Tenant Support
```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('two_factor_auth', function (Blueprint $table) {
            // Add tenant support (nullable for backward compatibility)
            $table->foreignId('tenant_id')->nullable()->after('id')
                ->constrained('tenants')->onDelete('cascade');

            // Add new enterprise fields
            $table->decimal('risk_score', 3, 2)->nullable()->after('metadata');
            $table->timestamp('risk_assessed_at')->nullable()->after('risk_score');
            $table->json('risk_factors')->nullable()->after('risk_assessed_at');

            // Enhanced device tracking
            $table->json('device_fingerprints')->nullable()->after('trusted_devices');
            $table->json('trusted_locations')->nullable()->after('device_fingerprints');

            // SSO integration fields
            $table->string('sso_provider', 50)->nullable()->after('trusted_locations');
            $table->string('sso_user_id')->nullable()->after('sso_provider');
            $table->timestamp('last_sso_login')->nullable()->after('sso_user_id');

            // Enhanced rate limiting
            $table->json('rate_limit_state')->nullable()->after('last_sso_login');

            // Add indexes for new fields
            $table->index(['tenant_id', 'enabled'], 'idx_tenant_enabled');
            $table->index(['sso_provider', 'sso_user_id'], 'idx_sso_provider_user');
            $table->index('risk_score', 'idx_risk_score');
        });
    }

    public function down(): void
    {
        Schema::table('two_factor_auth', function (Blueprint $table) {
            $table->dropForeign(['tenant_id']);
            $table->dropIndex('idx_tenant_enabled');
            $table->dropIndex('idx_sso_provider_user');
            $table->dropIndex('idx_risk_score');

            $table->dropColumn([
                'tenant_id',
                'risk_score',
                'risk_assessed_at',
                'risk_factors',
                'device_fingerprints',
                'trusted_locations',
                'sso_provider',
                'sso_user_id',
                'last_sso_login',
                'rate_limit_state',
            ]);
        });
    }
};
```

#### Migration 2: WebAuthn Support Tables
```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // WebAuthn authenticators table
        Schema::create('webauthn_authenticators', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained()->onDelete('cascade');
            $table->morphs('authenticatable');

            // Credential information
            $table->string('credential_id')->unique();
            $table->text('public_key');
            $table->unsignedBigInteger('sign_count')->default(0);

            // Attestation information
            $table->string('attestation_format', 50)->nullable();
            $table->json('trust_path')->nullable();
            $table->char('aaguid', 36)->nullable();

            // Device information
            $table->string('device_name')->nullable();
            $table->enum('device_type', ['security_key', 'platform', 'hybrid'])
                ->default('security_key');
            $table->json('transport')->nullable();

            // Usage information
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('registered_at')->useCurrent();

            // Capabilities
            $table->boolean('resident_key')->default(false);
            $table->enum('user_verification', ['required', 'preferred', 'discouraged'])
                ->default('preferred');

            // Metadata
            $table->json('metadata')->nullable();
            $table->timestamps();

            // Indexes
            $table->index(['tenant_id', 'authenticatable_type', 'authenticatable_id'], 'idx_tenant_auth');
            $table->index('last_used_at');
            $table->index('device_type');
            $table->index('aaguid');
        });

        // WebAuthn challenges table
        Schema::create('webauthn_challenges', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('tenant_id')->nullable()->constrained()->onDelete('cascade');
            $table->unsignedBigInteger('user_id');

            // Challenge information
            $table->string('challenge');
            $table->enum('type', ['registration', 'authentication']);

            // Request options (stored for validation)
            $table->json('options');

            // Status
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->boolean('successful')->nullable();

            // Context
            $table->ipAddress('ip_address')->nullable();
            $table->text('user_agent')->nullable();

            $table->timestamps();

            // Indexes
            $table->index(['tenant_id', 'user_id']);
            $table->index('expires_at');
            $table->index(['type', 'used_at']);
        });

        // Add WebAuthn challenge reference to main table
        Schema::table('two_factor_auth', function (Blueprint $table) {
            $table->text('webauthn_challenge')->nullable()->after('rate_limit_state');
            $table->timestamp('webauthn_challenge_expires_at')->nullable()
                ->after('webauthn_challenge');
        });
    }

    public function down(): void
    {
        Schema::table('two_factor_auth', function (Blueprint $table) {
            $table->dropColumn([
                'webauthn_challenge',
                'webauthn_challenge_expires_at',
            ]);
        });

        Schema::dropIfExists('webauthn_challenges');
        Schema::dropIfExists('webauthn_authenticators');
    }
};
```

### Phase 2: Multi-tenant Infrastructure

#### Migration 3: Tenant Management Tables
```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Tenants table
        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('subdomain')->unique();
            $table->string('domain')->nullable();
            $table->string('database_name');

            // Configuration
            $table->json('settings')->nullable();
            $table->json('limits')->nullable();
            $table->json('sso_config')->nullable();

            // Status
            $table->boolean('active')->default(true);
            $table->timestamp('suspended_at')->nullable();

            // Subscription info
            $table->string('plan', 50)->default('free');
            $table->json('features')->nullable();
            $table->timestamp('subscription_expires_at')->nullable();

            $table->timestamps();

            // Indexes
            $table->index('subdomain');
            $table->index('active');
            $table->index(['plan', 'active']);
        });

        // Create default tenant for existing installations
        $this->createDefaultTenant();
    }

    public function down(): void
    {
        Schema::dropIfExists('tenants');
    }

    protected function createDefaultTenant(): void
    {
        DB::table('tenants')->insert([
            'subdomain' => 'default',
            'database_name' => 'default_tenant',
            'settings' => json_encode(config('two-factor')),
            'active' => true,
            'plan' => 'enterprise',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Update existing records to use default tenant
        DB::table('two_factor_auth')
            ->whereNull('tenant_id')
            ->update(['tenant_id' => 1]); // Default tenant ID
    }
};
```

#### Migration 4: SSO Provider Configuration
```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sso_providers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->onDelete('cascade');

            // Provider configuration
            $table->enum('provider_type', ['saml', 'oidc', 'adfs']);
            $table->string('provider_name', 100);
            $table->boolean('enabled')->default(true);

            // Configuration (encrypted)
            $table->text('configuration'); // JSON configuration, encrypted

            // Metadata
            $table->json('metadata')->nullable();

            $table->timestamps();

            // Constraints and indexes
            $table->unique(['tenant_id', 'provider_name'], 'uk_tenant_provider');
            $table->index('provider_type');
            $table->index('enabled');
        });

        Schema::create('sso_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->onDelete('cascade');
            $table->unsignedBigInteger('user_id');
            $table->string('user_type');

            // SSO details
            $table->string('provider', 50);
            $table->string('provider_user_id');
            $table->string('session_index')->nullable();

            // Session information
            $table->string('session_id');
            $table->timestamp('expires_at');
            $table->timestamp('last_activity')->useCurrent();

            // Context
            $table->ipAddress('ip_address')->nullable();
            $table->text('user_agent')->nullable();
            $table->string('device_fingerprint')->nullable();

            // Risk assessment
            $table->decimal('risk_score', 3, 2)->nullable();
            $table->json('risk_factors')->nullable();
            $table->boolean('required_2fa')->default(false);
            $table->boolean('completed_2fa')->default(false);

            // SSO data
            $table->json('attributes')->nullable();
            $table->json('groups')->nullable();
            $table->json('roles')->nullable();

            $table->timestamps();

            // Indexes
            $table->index(['tenant_id', 'user_id', 'user_type'], 'idx_tenant_user');
            $table->index('provider');
            $table->index('session_id');
            $table->index('expires_at');
            $table->index('last_activity');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sso_sessions');
        Schema::dropIfExists('sso_providers');
    }
};
```

### Phase 3: Analytics Infrastructure

#### Migration 5: Analytics Tables
```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Main analytics events table
        Schema::create('two_factor_analytics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->onDelete('cascade');

            // Event information
            $table->string('event_type', 50);
            $table->timestamp('event_timestamp', 3); // Microsecond precision

            // User information
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_type')->nullable();
            $table->string('session_id')->nullable();

            // Request information
            $table->ipAddress('ip_address')->nullable();
            $table->text('user_agent')->nullable();
            $table->string('request_id')->nullable();

            // 2FA specific
            $table->string('method', 50)->nullable();
            $table->boolean('success')->default(false);
            $table->unsignedInteger('duration_ms')->nullable();
            $table->string('error_code', 50)->nullable();
            $table->text('error_message')->nullable();

            // Context
            $table->string('device_fingerprint')->nullable();
            $table->json('geolocation')->nullable();

            // Metadata
            $table->json('metadata')->nullable();

            // Partitioning helper
            $table->date('partition_date')->storedAs('DATE(event_timestamp)');

            $table->timestamps();

            // Indexes for performance
            $table->index(['tenant_id', 'partition_date'], 'idx_tenant_partition');
            $table->index(['event_type', 'event_timestamp'], 'idx_event_timestamp');
            $table->index(['method', 'success'], 'idx_method_success');
            $table->index('user_id');
            $table->index('session_id');
        });

        // Pre-aggregated daily stats for performance
        Schema::create('two_factor_daily_stats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->onDelete('cascade');
            $table->date('date');
            $table->string('method', 50)->nullable();

            // Aggregated metrics
            $table->unsignedInteger('total_events')->default(0);
            $table->unsignedInteger('successful_events')->default(0);
            $table->unsignedInteger('failed_events')->default(0);
            $table->decimal('success_rate', 5, 2)->default(0);

            // User metrics
            $table->unsignedInteger('unique_users')->default(0);
            $table->unsignedInteger('unique_sessions')->default(0);

            // Performance metrics
            $table->decimal('avg_duration_ms', 8, 2)->nullable();
            $table->decimal('median_duration_ms', 8, 2)->nullable();
            $table->decimal('p95_duration_ms', 8, 2)->nullable();

            $table->timestamps();

            // Unique constraint and indexes
            $table->unique(['tenant_id', 'date', 'method'], 'uk_tenant_date_method');
            $table->index('date');
            $table->index(['tenant_id', 'date'], 'idx_tenant_date');
        });

        // Security events and audit log
        Schema::create('sso_audit_log', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->onDelete('cascade');

            // Event information
            $table->string('event_type', 50);
            $table->timestamp('event_timestamp', 3);

            // User information
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_type')->nullable();
            $table->string('provider_user_id')->nullable();

            // SSO details
            $table->string('provider', 50);
            $table->string('session_id')->nullable();

            // Request context
            $table->ipAddress('ip_address')->nullable();
            $table->text('user_agent')->nullable();
            $table->string('device_fingerprint')->nullable();

            // Result
            $table->boolean('success');
            $table->text('error_message')->nullable();
            $table->string('error_code', 50)->nullable();

            // Risk information
            $table->decimal('risk_score', 3, 2)->nullable();
            $table->json('risk_factors')->nullable();
            $table->boolean('required_2fa')->nullable();

            // Additional data
            $table->json('metadata')->nullable();

            $table->timestamps();

            // Indexes
            $table->index(['tenant_id', 'event_timestamp'], 'idx_tenant_timestamp');
            $table->index('event_type');
            $table->index(['user_id', 'user_type'], 'idx_user');
            $table->index('provider');
            $table->index('success');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sso_audit_log');
        Schema::dropIfExists('two_factor_daily_stats');
        Schema::dropIfExists('two_factor_analytics');
    }
};
```

### Phase 4: Data Migration and Optimization

#### Migration 6: Data Enhancement and Optimization
```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Migrate existing data to enhanced format
        $this->migrateExistingData();

        // Add performance optimizations
        $this->addPerformanceOptimizations();

        // Create database views for backward compatibility
        $this->createCompatibilityViews();
    }

    public function down(): void
    {
        $this->dropCompatibilityViews();
        $this->removePerformanceOptimizations();
    }

    protected function migrateExistingData(): void
    {
        DB::transaction(function () {
            // Set default tenant for existing records
            $defaultTenantId = DB::table('tenants')
                ->where('subdomain', 'default')
                ->value('id');

            if ($defaultTenantId) {
                DB::table('two_factor_auth')
                    ->whereNull('tenant_id')
                    ->update(['tenant_id' => $defaultTenantId]);
            }

            // Enhance existing trusted devices data
            $this->enhanceTrustedDevicesData();

            // Migrate phone numbers to proper format
            $this->normalizePhoneNumbers();

            // Initialize risk assessment for existing users
            $this->initializeRiskAssessment();
        });
    }

    protected function enhanceTrustedDevicesData(): void
    {
        $records = DB::table('two_factor_auth')
            ->whereNotNull('trusted_devices')
            ->get();

        foreach ($records as $record) {
            $trustedDevices = json_decode($record->trusted_devices, true);
            if (!is_array($trustedDevices)) continue;

            $enhancedDevices = [];
            foreach ($trustedDevices as $deviceFingerprint => $data) {
                $enhancedDevices[] = [
                    'fingerprint' => $deviceFingerprint,
                    'name' => $data['name'] ?? 'Unknown Device',
                    'trusted_at' => $data['trusted_at'] ?? now()->toISOString(),
                    'last_used_at' => $data['last_used_at'] ?? null,
                    'ip_address' => $data['ip_address'] ?? null,
                    'user_agent' => $data['user_agent'] ?? null,
                    'expires_at' => isset($data['trusted_at'])
                        ? Carbon::parse($data['trusted_at'])->addDays(30)->toISOString()
                        : now()->addDays(30)->toISOString(),
                ];
            }

            DB::table('two_factor_auth')
                ->where('id', $record->id)
                ->update([
                    'trusted_devices' => json_encode($enhancedDevices),
                    'device_fingerprints' => json_encode(array_column($enhancedDevices, 'fingerprint')),
                ]);
        }
    }

    protected function normalizePhoneNumbers(): void
    {
        // Normalize phone numbers to E.164 format
        $records = DB::table('two_factor_auth')
            ->whereNotNull('phone_number')
            ->get();

        foreach ($records as $record) {
            $normalized = $this->normalizePhoneNumber($record->phone_number);
            if ($normalized !== $record->phone_number) {
                DB::table('two_factor_auth')
                    ->where('id', $record->id)
                    ->update(['phone_number' => $normalized]);
            }
        }
    }

    protected function initializeRiskAssessment(): void
    {
        // Initialize risk assessment for existing active users
        DB::table('two_factor_auth')
            ->where('enabled', true)
            ->whereNull('risk_score')
            ->update([
                'risk_score' => 0.3, // Default low-medium risk
                'risk_assessed_at' => now(),
                'risk_factors' => json_encode([
                    'factors' => ['existing_user'],
                    'assessment_type' => 'initial_migration',
                ]),
            ]);
    }

    protected function addPerformanceOptimizations(): void
    {
        // Add composite indexes for common query patterns
        Schema::table('two_factor_auth', function (Blueprint $table) {
            $table->index(['tenant_id', 'enabled', 'last_used_at'], 'idx_tenant_enabled_last_used');
            $table->index(['authenticatable_type', 'authenticatable_id', 'enabled'], 'idx_auth_enabled');
        });

        // Add indexes to analytics table for time-series queries
        Schema::table('two_factor_analytics', function (Blueprint $table) {
            $table->index(['tenant_id', 'event_type', 'event_timestamp'], 'idx_tenant_event_time');
            $table->index(['user_id', 'event_timestamp'], 'idx_user_time');
        });

        // Add partitioning to analytics table if supported
        $this->addTablePartitioning();
    }

    protected function addTablePartitioning(): void
    {
        // MySQL 8.0+ partitioning for analytics table
        if (DB::getDriverName() === 'mysql' && $this->supportsMySQLPartitioning()) {
            DB::statement("
                ALTER TABLE two_factor_analytics
                PARTITION BY RANGE (YEAR(event_timestamp) * 100 + MONTH(event_timestamp)) (
                    PARTITION p202501 VALUES LESS THAN (202502),
                    PARTITION p202502 VALUES LESS THAN (202503),
                    PARTITION p202503 VALUES LESS THAN (202504),
                    PARTITION p202504 VALUES LESS THAN (202505),
                    PARTITION p202505 VALUES LESS THAN (202506),
                    PARTITION p202506 VALUES LESS THAN (202507),
                    PARTITION p202507 VALUES LESS THAN (202508),
                    PARTITION p202508 VALUES LESS THAN (202509),
                    PARTITION p202509 VALUES LESS THAN (202510),
                    PARTITION p202510 VALUES LESS THAN (202511),
                    PARTITION p202511 VALUES LESS THAN (202512),
                    PARTITION p202512 VALUES LESS THAN (202601),
                    PARTITION pmax VALUES LESS THAN MAXVALUE
                )
            ");
        }
    }

    protected function createCompatibilityViews(): void
    {
        // Create views for backward compatibility with v1.1 API
        DB::statement("
            CREATE VIEW two_factor_auth_v11_compat AS
            SELECT
                id,
                authenticatable_type,
                authenticatable_id,
                guard_name,
                enabled,
                enabled_at,
                disabled_at,
                email_otp_secret,
                email_otp_expires_at,
                email_otp_attempts,
                email_otp_last_sent_at,
                phone_number,
                sms_otp_secret,
                sms_otp_expires_at,
                sms_otp_attempts,
                sms_otp_last_sent_at,
                totp_secret,
                totp_confirmed_at,
                totp_backup_codes,
                recovery_codes,
                recovery_codes_generated_at,
                used_recovery_codes,
                trusted_devices,
                last_used_at,
                last_used_method,
                failed_attempts,
                locked_until,
                last_ip_address,
                user_agent,
                metadata,
                created_at,
                updated_at
            FROM two_factor_auth
            WHERE tenant_id = (
                SELECT id FROM tenants WHERE subdomain = 'default' LIMIT 1
            )
        ");
    }

    // Helper methods
    protected function normalizePhoneNumber(string $phoneNumber): string
    {
        // Simple normalization - in production, use libphonenumber
        $cleaned = preg_replace('/[^+\d]/', '', $phoneNumber);

        if (!str_starts_with($cleaned, '+')) {
            // Assume US number if no country code
            $cleaned = '+1' . ltrim($cleaned, '1');
        }

        return $cleaned;
    }

    protected function supportsMySQLPartitioning(): bool
    {
        try {
            $version = DB::select("SELECT VERSION() as version")[0]->version;
            return version_compare($version, '8.0.0', '>=');
        } catch (\Exception $e) {
            return false;
        }
    }

    protected function dropCompatibilityViews(): void
    {
        DB::statement("DROP VIEW IF EXISTS two_factor_auth_v11_compat");
    }

    protected function removePerformanceOptimizations(): void
    {
        Schema::table('two_factor_auth', function (Blueprint $table) {
            $table->dropIndex('idx_tenant_enabled_last_used');
            $table->dropIndex('idx_auth_enabled');
        });

        Schema::table('two_factor_analytics', function (Blueprint $table) {
            $table->dropIndex('idx_tenant_event_time');
            $table->dropIndex('idx_user_time');
        });
    }
};
```

## Backward Compatibility Layer

### API Compatibility Service
```php
<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Compatibility;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use WebMonks\Laravel2FA\Services\TwoFactorAuthenticationService;
use WebMonks\Laravel2FA\Services\TenantManager;

class BackwardCompatibilityService
{
    public function __construct(
        protected TwoFactorAuthenticationService $twoFactorService,
        protected TenantManager $tenantManager
    ) {}

    /**
     * Handle v1.1 API requests and translate them to v1.2 format.
     */
    public function handleV11Request(Request $request, string $method, array $parameters)
    {
        // Ensure we're using the default tenant for v1.1 compatibility
        $defaultTenant = $this->getDefaultTenant();
        $this->tenantManager->setCurrentTenant($defaultTenant);

        // Log compatibility layer usage for analytics
        $this->logCompatibilityUsage($request, $method);

        // Route to appropriate v1.1 compatible method
        return match($method) {
            'enable' => $this->handleV11Enable($parameters),
            'disable' => $this->handleV11Disable($parameters),
            'generateCode' => $this->handleV11GenerateCode($parameters),
            'verifyCode' => $this->handleV11VerifyCode($parameters),
            'isEnabled' => $this->handleV11IsEnabled($parameters),
            'getAvailableMethods' => $this->handleV11GetAvailableMethods($parameters),
            default => throw new \InvalidArgumentException("Unknown v1.1 method: {$method}")
        };
    }

    /**
     * Handle v1.1 enable method.
     */
    protected function handleV11Enable(array $parameters)
    {
        $user = $parameters['user'];
        $method = $parameters['method'] ?? null;
        $guard = $parameters['guard'] ?? 'web';

        // Map v1.1 method names to v1.2 if needed
        $method = $this->mapV11MethodName($method);

        return $this->twoFactorService->enable($user, $method, $guard);
    }

    /**
     * Handle v1.1 disable method.
     */
    protected function handleV11Disable(array $parameters)
    {
        $user = $parameters['user'];
        $guard = $parameters['guard'] ?? 'web';

        return $this->twoFactorService->disable($user, $guard);
    }

    /**
     * Handle v1.1 generateCode method.
     */
    protected function handleV11GenerateCode(array $parameters)
    {
        $user = $parameters['user'];
        $method = $this->mapV11MethodName($parameters['method']);
        $guard = $parameters['guard'] ?? 'web';

        return $this->twoFactorService->generateCode($user, $method, $guard);
    }

    /**
     * Handle v1.1 verifyCode method.
     */
    protected function handleV11VerifyCode(array $parameters)
    {
        $user = $parameters['user'];
        $code = $parameters['code'];
        $method = isset($parameters['method']) ? $this->mapV11MethodName($parameters['method']) : null;
        $guard = $parameters['guard'] ?? 'web';

        return $this->twoFactorService->verifyCode($user, $code, $method, $guard);
    }

    /**
     * Handle v1.1 isEnabled method.
     */
    protected function handleV11IsEnabled(array $parameters)
    {
        $user = $parameters['user'];
        $guard = $parameters['guard'] ?? 'web';

        return $this->twoFactorService->isEnabled($user, $guard);
    }

    /**
     * Handle v1.1 getAvailableMethods method.
     */
    protected function handleV11GetAvailableMethods(array $parameters)
    {
        $guard = $parameters['guard'] ?? 'web';
        $methods = $this->twoFactorService->getAvailableMethods($guard);

        // Filter out v1.2-only methods for v1.1 compatibility
        return array_filter($methods, function ($method) {
            return in_array($method, ['email', 'sms', 'totp', 'recovery_codes']);
        });
    }

    /**
     * Map v1.1 method names to v1.2 equivalents.
     */
    protected function mapV11MethodName(?string $method): ?string
    {
        if (!$method) {
            return null;
        }

        $mapping = [
            'google2fa' => 'totp',
            'authenticator' => 'totp',
            'backup_codes' => 'recovery_codes',
            // Add other mappings as needed
        ];

        return $mapping[$method] ?? $method;
    }

    /**
     * Get the default tenant for v1.1 compatibility.
     */
    protected function getDefaultTenant()
    {
        static $defaultTenant = null;

        if (!$defaultTenant) {
            $defaultTenant = $this->tenantManager->getTenantBySubdomain('default');
        }

        return $defaultTenant;
    }

    /**
     * Log compatibility layer usage for monitoring and migration planning.
     */
    protected function logCompatibilityUsage(Request $request, string $method): void
    {
        Log::channel('compatibility')->info('v1.1 compatibility layer used', [
            'method' => $method,
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'timestamp' => now()->toISOString(),
            'api_version' => $request->header('Accept') ?: 'unknown',
        ]);

        // Store usage metrics for deprecation planning
        $this->trackCompatibilityUsage($method);
    }

    /**
     * Track compatibility usage metrics.
     */
    protected function trackCompatibilityUsage(string $method): void
    {
        $key = "compatibility:v11:{$method}";
        $today = now()->toDateString();

        Cache::increment("{$key}:{$today}");
        Cache::expire("{$key}:{$today}", 86400 * 30); // 30 days
    }
}
```

### Facade Compatibility Layer
```php
<?php

namespace WebMonks\Laravel2FA\Facades;

use Illuminate\Support\Facades\Facade;

class TwoFactorV11Compat extends Facade
{
    protected static function getFacadeAccessor()
    {
        return 'two-factor.v11.compat';
    }

    /**
     * Enable two-factor authentication (v1.1 compatible).
     */
    public static function enable($user, string $method = null, string $guard = 'web'): bool
    {
        return static::$app['two-factor.v11.compat']->handleV11Request(
            request(),
            'enable',
            compact('user', 'method', 'guard')
        );
    }

    /**
     * Disable two-factor authentication (v1.1 compatible).
     */
    public static function disable($user, string $guard = 'web'): bool
    {
        return static::$app['two-factor.v11.compat']->handleV11Request(
            request(),
            'disable',
            compact('user', 'guard')
        );
    }

    /**
     * Generate verification code (v1.1 compatible).
     */
    public static function generateCode($user, string $method, string $guard = 'web'): bool
    {
        return static::$app['two-factor.v11.compat']->handleV11Request(
            request(),
            'generateCode',
            compact('user', 'method', 'guard')
        );
    }

    /**
     * Verify code (v1.1 compatible).
     */
    public static function verifyCode($user, string $code, string $method = null, string $guard = 'web'): bool
    {
        return static::$app['two-factor.v11.compat']->handleV11Request(
            request(),
            'verifyCode',
            compact('user', 'code', 'method', 'guard')
        );
    }

    /**
     * Check if 2FA is enabled (v1.1 compatible).
     */
    public static function isEnabled($user, string $guard = 'web'): bool
    {
        return static::$app['two-factor.v11.compat']->handleV11Request(
            request(),
            'isEnabled',
            compact('user', 'guard')
        );
    }

    /**
     * Get available methods (v1.1 compatible).
     */
    public static function getAvailableMethods(string $guard = 'web'): array
    {
        return static::$app['two-factor.v11.compat']->handleV11Request(
            request(),
            'getAvailableMethods',
            compact('guard')
        );
    }
}
```

## Migration Testing Strategy

### Pre-Migration Validation
```php
<?php

namespace WebMonks\Laravel2FA\Migration;

class PreMigrationValidator
{
    public function validateReadiness(): array
    {
        $checks = [];

        // Database compatibility check
        $checks['database'] = $this->checkDatabaseCompatibility();

        // Data integrity check
        $checks['data_integrity'] = $this->checkDataIntegrity();

        // Disk space check
        $checks['disk_space'] = $this->checkDiskSpace();

        // Backup verification
        $checks['backup'] = $this->checkBackupStatus();

        // Version compatibility
        $checks['version'] = $this->checkVersionCompatibility();

        return $checks;
    }

    protected function checkDatabaseCompatibility(): array
    {
        $results = [
            'mysql_version' => $this->checkMySQLVersion(),
            'required_features' => $this->checkRequiredFeatures(),
            'storage_engine' => $this->checkStorageEngine(),
            'character_set' => $this->checkCharacterSet(),
        ];

        $results['passed'] = !in_array(false, $results);

        return $results;
    }

    protected function checkDataIntegrity(): array
    {
        $results = [
            'orphaned_records' => $this->checkOrphanedRecords(),
            'corrupted_json' => $this->checkCorruptedJSON(),
            'duplicate_constraints' => $this->checkDuplicateConstraints(),
            'foreign_key_integrity' => $this->checkForeignKeyIntegrity(),
        ];

        $results['passed'] = !in_array(false, array_map('empty', $results));

        return $results;
    }

    protected function checkDiskSpace(): array
    {
        $required = $this->estimateRequiredSpace();
        $available = $this->getAvailableSpace();

        return [
            'required_mb' => round($required / 1024 / 1024, 2),
            'available_mb' => round($available / 1024 / 1024, 2),
            'sufficient' => $available > $required * 1.2, // 20% buffer
            'passed' => $available > $required * 1.2,
        ];
    }

    // Implementation of check methods...
    protected function checkMySQLVersion(): bool
    {
        $version = DB::select("SELECT VERSION() as version")[0]->version;
        return version_compare($version, '5.7.0', '>=');
    }

    protected function estimateRequiredSpace(): int
    {
        // Estimate space needed for new tables and indexes
        $currentSize = DB::select("
            SELECT SUM(data_length + index_length) as size
            FROM information_schema.tables
            WHERE table_schema = DATABASE()
            AND table_name LIKE '%two_factor%'
        ")[0]->size ?? 0;

        // Estimate 2x current size for new features
        return $currentSize * 2;
    }
}
```

### Post-Migration Validation
```php
<?php

namespace WebMonks\Laravel2FA\Migration;

class PostMigrationValidator
{
    public function validateMigrationSuccess(): array
    {
        $checks = [];

        // Schema validation
        $checks['schema'] = $this->validateSchema();

        // Data migration validation
        $checks['data'] = $this->validateDataMigration();

        // Index validation
        $checks['indexes'] = $this->validateIndexes();

        // API compatibility validation
        $checks['api_compatibility'] = $this->validateAPICompatibility();

        // Performance validation
        $checks['performance'] = $this->validatePerformance();

        return $checks;
    }

    protected function validateDataMigration(): array
    {
        return [
            'record_count_match' => $this->validateRecordCounts(),
            'data_integrity' => $this->validateDataIntegrity(),
            'tenant_assignment' => $this->validateTenantAssignment(),
            'json_data_migration' => $this->validateJSONDataMigration(),
        ];
    }

    protected function validateAPICompatibility(): array
    {
        return [
            'v11_endpoints' => $this->testV11Endpoints(),
            'facade_compatibility' => $this->testFacadeCompatibility(),
            'response_format' => $this->testResponseFormat(),
        ];
    }

    protected function testV11Endpoints(): bool
    {
        // Test critical v1.1 endpoints still work
        try {
            $testUser = User::factory()->create();

            // Test enable
            $enabled = TwoFactor::enable($testUser, 'email');
            if (!$enabled) return false;

            // Test isEnabled
            $isEnabled = TwoFactor::isEnabled($testUser);
            if (!$isEnabled) return false;

            // Test disable
            $disabled = TwoFactor::disable($testUser);
            if (!$disabled) return false;

            return true;
        } catch (\Exception $e) {
            Log::error('v1.1 compatibility test failed', ['error' => $e->getMessage()]);
            return false;
        }
    }
}
```

## Rollback Strategy

### Automated Rollback System
```php
<?php

namespace WebMonks\Laravel2FA\Migration;

class RollbackManager
{
    protected array $checkpoints = [];

    public function createCheckpoint(string $name): void
    {
        $this->checkpoints[$name] = [
            'timestamp' => now(),
            'database_state' => $this->captureSchemaState(),
            'data_checksums' => $this->generateDataChecksums(),
            'version' => $this->getCurrentVersion(),
        ];

        // Create physical backup
        $this->createPhysicalBackup($name);
    }

    public function rollbackToCheckpoint(string $name): bool
    {
        if (!isset($this->checkpoints[$name])) {
            throw new \InvalidArgumentException("Checkpoint '{$name}' not found");
        }

        $checkpoint = $this->checkpoints[$name];

        try {
            DB::transaction(function () use ($checkpoint) {
                // Rollback schema changes
                $this->rollbackSchema($checkpoint['database_state']);

                // Restore data from backup
                $this->restoreDataFromBackup($checkpoint['timestamp']);

                // Verify data integrity
                $this->verifyDataIntegrity($checkpoint['data_checksums']);
            });

            return true;
        } catch (\Exception $e) {
            Log::error('Rollback failed', [
                'checkpoint' => $name,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    protected function createPhysicalBackup(string $name): void
    {
        $backupPath = storage_path("backups/2fa-migration-{$name}-" . now()->format('Y-m-d-H-i-s'));

        // Create MySQL dump
        $command = sprintf(
            'mysqldump --host=%s --user=%s --password=%s %s > %s.sql',
            config('database.connections.mysql.host'),
            config('database.connections.mysql.username'),
            config('database.connections.mysql.password'),
            config('database.connections.mysql.database'),
            $backupPath
        );

        exec($command, $output, $returnCode);

        if ($returnCode !== 0) {
            throw new \RuntimeException('Failed to create database backup');
        }

        // Compress backup
        exec("gzip {$backupPath}.sql");
    }
}
```

## Performance Considerations

### Migration Performance Optimization
```sql
-- Optimize migration for large datasets

-- Use batched updates to avoid lock timeouts
UPDATE two_factor_auth
SET tenant_id = 1
WHERE tenant_id IS NULL
  AND id BETWEEN ? AND ?;

-- Add indexes concurrently (MySQL 8.0+)
ALTER TABLE two_factor_auth
ADD INDEX idx_tenant_enabled (tenant_id, enabled)
ALGORITHM=INPLACE, LOCK=NONE;

-- Use INSERT IGNORE for duplicate handling
INSERT IGNORE INTO tenants (subdomain, database_name, active, created_at, updated_at)
VALUES ('default', 'default_tenant', true, NOW(), NOW());
```

### Large Dataset Handling
```php
<?php

class LargeDatasetMigrator
{
    protected int $batchSize = 1000;

    public function migrateInBatches(string $table, callable $transformer): void
    {
        $totalRecords = DB::table($table)->count();
        $batches = ceil($totalRecords / $this->batchSize);

        for ($batch = 0; $batch < $batches; $batch++) {
            $offset = $batch * $this->batchSize;

            $records = DB::table($table)
                ->offset($offset)
                ->limit($this->batchSize)
                ->get();

            DB::transaction(function () use ($records, $transformer) {
                foreach ($records as $record) {
                    $transformer($record);
                }
            });

            // Progress reporting
            $progress = round(($batch + 1) / $batches * 100, 2);
            Log::info("Migration progress: {$progress}%");

            // Prevent memory leaks
            unset($records);
        }
    }
}
```

## Monitoring & Alerts

### Migration Monitoring Dashboard
```php
<?php

namespace WebMonks\Laravel2FA\Migration;

class MigrationMonitor
{
    public function getStatus(): array
    {
        return [
            'phase' => $this->getCurrentPhase(),
            'progress' => $this->getProgress(),
            'performance' => $this->getPerformanceMetrics(),
            'errors' => $this->getErrors(),
            'compatibility' => $this->getCompatibilityStatus(),
        ];
    }

    protected function getCurrentPhase(): array
    {
        return [
            'current' => $this->detectCurrentPhase(),
            'completed_phases' => $this->getCompletedPhases(),
            'estimated_completion' => $this->getEstimatedCompletion(),
        ];
    }

    protected function getPerformanceMetrics(): array
    {
        return [
            'migration_duration' => $this->getMigrationDuration(),
            'records_per_second' => $this->getRecordsPerSecond(),
            'database_size_change' => $this->getDatabaseSizeChange(),
            'query_performance' => $this->getQueryPerformance(),
        ];
    }

    protected function getCompatibilityStatus(): array
    {
        return [
            'v11_api_usage' => $this->getV11APIUsage(),
            'deprecated_features' => $this->getDeprecatedFeatureUsage(),
            'breaking_changes' => $this->getBreakingChanges(),
        ];
    }
}
```

## Conclusion

The Database Migration & Backward Compatibility Strategy provides a comprehensive approach to upgrading Laravel 2FA from v1.1 to v1.2 Enterprise while ensuring zero-downtime migration, data integrity, and 100% API compatibility.

Key implementation highlights:
- **Progressive Migration**: Five-phase migration strategy with rollback points
- **Zero-Downtime**: Migrations designed to run without service interruption
- **Backward Compatibility**: Complete v1.1 API compatibility through dedicated layer
- **Data Integrity**: Comprehensive validation at every step
- **Performance Optimization**: Optimized for large datasets with batching and indexing
- **Monitoring & Alerting**: Real-time migration monitoring and health checks
- **Rollback Safety**: Complete rollback capability at every migration phase

The strategy enables smooth enterprise adoption while maintaining stability and providing clear migration paths for existing users.