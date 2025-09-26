# Laravel 2FA v1.2 Enterprise Installation Guide

This comprehensive guide covers the complete installation and setup process for Laravel 2FA v1.2 Enterprise edition.

## Table of Contents

- [System Requirements](#system-requirements)
- [Pre-Installation Checklist](#pre-installation-checklist)
- [Installation Methods](#installation-methods)
- [Enterprise Configuration](#enterprise-configuration)
- [Database Setup](#database-setup)
- [Security Configuration](#security-configuration)
- [Multi-Tenant Setup](#multi-tenant-setup)
- [SSO Integration](#sso-integration)
- [WebAuthn Configuration](#webauthn-configuration)
- [Analytics Dashboard Setup](#analytics-dashboard-setup)
- [Health Checks](#health-checks)
- [Troubleshooting](#troubleshooting)

## System Requirements

### Minimum Requirements
- **PHP**: 8.1+ with required extensions
- **Laravel**: 10.0+ (supports 11.x, 12.x)
- **Database**: MySQL 8.0+, PostgreSQL 13+, or MongoDB 5.0+
- **Cache**: Redis 6.0+ or Memcached 1.6+
- **Memory**: 256MB PHP memory limit (512MB recommended)
- **Disk Space**: 100MB free space for package and logs

### PHP Extensions Required
```bash
# Core extensions
php-openssl
php-json
php-mbstring
php-xml
php-curl
php-zip

# Database extensions
php-mysql      # For MySQL
php-pgsql      # For PostgreSQL
php-mongodb    # For MongoDB

# Cache extensions
php-redis      # For Redis
php-memcached  # For Memcached

# Enterprise features
php-ldap       # For Active Directory/LDAP
php-gmp        # For WebAuthn cryptographic operations
php-bcmath     # For high-precision calculations
```

### Production Environment Requirements
- **SSL Certificate**: Valid SSL/TLS certificate for HTTPS
- **Load Balancer**: For high-availability deployments
- **Monitoring**: Application performance monitoring (APM) solution
- **Backup System**: Automated backup solution for database and files
- **Security Tools**: Web Application Firewall (WAF) recommended

## Pre-Installation Checklist

### ✅ Environment Preparation
- [ ] Verify PHP version and extensions
- [ ] Confirm Laravel compatibility
- [ ] Set up database server with proper credentials
- [ ] Configure Redis/cache server
- [ ] Obtain SSL certificate for production
- [ ] Set up monitoring and logging infrastructure

### ✅ Security Prerequisites
- [ ] Generate secure application key (`php artisan key:generate`)
- [ ] Configure secure session settings
- [ ] Set up proper file permissions (storage and bootstrap/cache)
- [ ] Configure firewall rules
- [ ] Set up regular security updates

### ✅ Enterprise License
- [ ] Obtain enterprise license key
- [ ] Verify license activation
- [ ] Configure license in environment variables

## Installation Methods

### Method 1: Composer Installation (Recommended)

```bash
# 1. Install the package
composer require webmonks/laravel-2fa

# 2. Run enterprise installation wizard
php artisan two-factor:install --enterprise

# 3. Publish enterprise configuration files
php artisan vendor:publish --tag=two-factor-enterprise --force

# 4. Run database migrations
php artisan migrate

# 5. Install Node.js dependencies for dashboard
npm install && npm run build

# 6. Set up queue workers for background processing
php artisan queue:table
php artisan migrate
```

### Method 2: Manual Installation

```bash
# 1. Download enterprise package
wget https://releases.webmonks.in/laravel-2fa/v1.2/enterprise.tar.gz

# 2. Extract to vendor directory
tar -xzf enterprise.tar.gz -C vendor/webmonks/

# 3. Run manual setup
php artisan two-factor:setup --manual

# 4. Configure autoloader
composer dump-autoload
```

## Enterprise Configuration

### Environment Variables

Create or update your `.env` file with enterprise configuration:

```env
# Laravel 2FA Enterprise License
TWO_FACTOR_LICENSE_KEY=your-enterprise-license-key
TWO_FACTOR_ENTERPRISE_MODE=true

# Core Configuration
TWO_FACTOR_EMAIL_ENABLED=true
TWO_FACTOR_SMS_ENABLED=true
TWO_FACTOR_TOTP_ENABLED=true
TWO_FACTOR_WEBAUTHN_ENABLED=true
TWO_FACTOR_RECOVERY_CODES_ENABLED=true

# Enterprise Features
TWO_FACTOR_ANALYTICS_ENABLED=true
TWO_FACTOR_MULTI_TENANT_ENABLED=false
TWO_FACTOR_SSO_ENABLED=false
TWO_FACTOR_GRAPHQL_ENABLED=true

# Database Configuration
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=laravel_2fa_enterprise
DB_USERNAME=your_username
DB_PASSWORD=your_secure_password

# Redis Configuration
REDIS_HOST=127.0.0.1
REDIS_PASSWORD=your_redis_password
REDIS_PORT=6379
REDIS_DB=0

# Queue Configuration
QUEUE_CONNECTION=redis
QUEUE_DEFAULT=default
QUEUE_FAILED_DRIVER=database-uuids

# Broadcasting for Real-time Features
BROADCAST_DRIVER=pusher
PUSHER_APP_ID=your_pusher_app_id
PUSHER_APP_KEY=your_pusher_key
PUSHER_APP_SECRET=your_pusher_secret
PUSHER_APP_CLUSTER=your_cluster

# Mail Configuration
MAIL_MAILER=smtp
MAIL_HOST=your-smtp-host
MAIL_PORT=587
MAIL_USERNAME=your-smtp-username
MAIL_PASSWORD=your-smtp-password
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS=noreply@yourapp.com
MAIL_FROM_NAME="Your App Name"

# SMS Provider Configuration (Twilio recommended)
TWILIO_SID=your_twilio_sid
TWILIO_TOKEN=your_twilio_token
TWILIO_FROM=+1234567890

# Enterprise Security
TWO_FACTOR_ENCRYPTION_ENABLED=true
TWO_FACTOR_RATE_LIMITING_ENABLED=true
TWO_FACTOR_AUDIT_LOGGING_ENABLED=true

# Monitoring & Health Checks
TWO_FACTOR_HEALTH_MONITORING=true
TWO_FACTOR_METRICS_ENABLED=true
TWO_FACTOR_LOG_LEVEL=info
```

### Configuration File Customization

Edit the published configuration files:

```bash
# Main configuration
config/two-factor.php

# Enterprise features
config/analytics.php
config/multi-tenant.php
config/sso.php
config/monitoring.php
```

## Database Setup

### Standard Database Migration

```bash
# Run all migrations
php artisan migrate

# Verify tables were created
php artisan db:show --counts
```

### Enterprise Database Features

```bash
# Set up analytics tables with partitioning
php artisan two-factor:setup-analytics-db

# Configure multi-tenant database structure
php artisan two-factor:setup-tenant-db

# Set up audit logging tables
php artisan two-factor:setup-audit-db

# Create indexes for performance
php artisan two-factor:optimize-database
```

### Database Optimization

```sql
-- Add custom indexes for enterprise features
CREATE INDEX idx_2fa_user_tenant ON two_factor_auth(user_id, tenant_id);
CREATE INDEX idx_2fa_created_at ON two_factor_auth(created_at);
CREATE INDEX idx_analytics_tenant_date ON two_factor_analytics_events(tenant_id, created_at);

-- Set up partitioning for analytics tables (MySQL 8.0+)
ALTER TABLE two_factor_analytics_events
PARTITION BY RANGE (YEAR(created_at)) (
    PARTITION p2024 VALUES LESS THAN (2025),
    PARTITION p2025 VALUES LESS THAN (2026),
    PARTITION pmax VALUES LESS THAN MAXVALUE
);
```

## Security Configuration

### SSL/TLS Setup

```bash
# Generate self-signed certificate for development
openssl req -x509 -nodes -days 365 -newkey rsa:2048 \
  -keyout /etc/ssl/private/laravel-2fa.key \
  -out /etc/ssl/certs/laravel-2fa.crt

# Configure nginx/Apache for SSL termination
# See operations/infrastructure.md for detailed web server configuration
```

### Encryption Keys

```bash
# Generate application encryption key
php artisan key:generate

# Generate two-factor specific encryption key
php artisan two-factor:generate-key

# Store keys securely in environment
echo "TWO_FACTOR_ENCRYPTION_KEY=$(php artisan two-factor:show-key)" >> .env
```

### Security Headers

Configure your web server to add security headers:

```nginx
# Nginx configuration
add_header X-Frame-Options DENY;
add_header X-Content-Type-Options nosniff;
add_header X-XSS-Protection "1; mode=block";
add_header Strict-Transport-Security "max-age=31536000; includeSubDomains" always;
add_header Content-Security-Policy "default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline';";
add_header Referrer-Policy "strict-origin-when-cross-origin";
```

## Multi-Tenant Setup

### Enable Multi-Tenancy

```bash
# Configure multi-tenant mode
php artisan two-factor:enable-tenancy

# Create tenant database structure
php artisan migrate --path=database/migrations/tenant

# Set up tenant identification
php artisan vendor:publish --tag=tenant-config
```

### Tenant Configuration

```php
// config/multi-tenant.php
return [
    'enabled' => env('TWO_FACTOR_MULTI_TENANT_ENABLED', false),
    'identification' => [
        'strategy' => 'subdomain', // 'subdomain', 'domain', 'header', 'path'
        'resolve_tenant_callback' => null,
    ],
    'database' => [
        'strategy' => 'single_database', // 'single_database', 'separate_databases'
        'tenant_column' => 'tenant_id',
        'connection_template' => 'tenant_%s',
    ],
];
```

### Create First Tenant

```bash
# Create a new tenant
php artisan tenant:create \
  --name="Acme Corporation" \
  --domain="acme.yourapp.com" \
  --database="tenant_acme"

# Configure tenant-specific settings
php artisan tenant:config acme \
  --setting="two_factor.enabled_methods" \
  --value='["email","sms","totp","webauthn"]'
```

## SSO Integration

### SAML 2.0 Configuration

```bash
# Generate SAML certificates
php artisan two-factor:generate-saml-certs

# Configure Azure AD SAML
php artisan two-factor:configure-saml azure-ad \
  --entity-id="https://sts.windows.net/{tenant-id}/" \
  --sso-url="https://login.microsoftonline.com/{tenant-id}/saml2" \
  --certificate="path/to/azure-ad-cert.pem"
```

### OAuth2/OpenID Connect Setup

```bash
# Configure Azure AD OIDC
php artisan two-factor:configure-oidc azure-ad \
  --client-id="your-client-id" \
  --client-secret="your-client-secret" \
  --tenant-id="your-tenant-id"

# Test SSO configuration
php artisan two-factor:test-sso azure-ad
```

### Active Directory/LDAP Integration

```bash
# Configure LDAP connection
php artisan two-factor:configure-ldap \
  --server="ldap://dc1.company.com" \
  --bind-dn="CN=service,OU=Users,DC=company,DC=com" \
  --bind-password="secure-password" \
  --base-dn="OU=Users,DC=company,DC=com"

# Test LDAP connectivity
php artisan two-factor:test-ldap
```

## WebAuthn Configuration

### Enable WebAuthn/FIDO2

```bash
# Generate WebAuthn configuration
php artisan two-factor:setup-webauthn

# Test WebAuthn functionality
php artisan two-factor:test-webauthn
```

### WebAuthn Environment Variables

```env
# WebAuthn Configuration
TWO_FACTOR_WEBAUTHN_ENABLED=true
TWO_FACTOR_WEBAUTHN_RP_NAME="Your App Name"
TWO_FACTOR_WEBAUTHN_RP_ID=yourapp.com
TWO_FACTOR_WEBAUTHN_TIMEOUT=60000

# Security Settings
TWO_FACTOR_WEBAUTHN_USER_VERIFICATION=preferred
TWO_FACTOR_WEBAUTHN_ATTESTATION=none
TWO_FACTOR_WEBAUTHN_ENFORCE_HTTPS=true
```

## Analytics Dashboard Setup

### Install Dashboard Dependencies

```bash
# Install Node.js dependencies
npm install

# Build dashboard assets
npm run production

# Configure real-time broadcasting
php artisan queue:work --queue=analytics,default
```

### Dashboard Configuration

```bash
# Enable analytics dashboard
php artisan two-factor:enable-analytics

# Set up analytics aggregation
php artisan two-factor:setup-analytics-aggregation

# Configure dashboard permissions
php artisan two-factor:setup-dashboard-permissions
```

### Real-time Features

```env
# WebSocket Configuration
BROADCAST_DRIVER=pusher
PUSHER_APP_ID=your_app_id
PUSHER_APP_KEY=your_key
PUSHER_APP_SECRET=your_secret
PUSHER_APP_CLUSTER=us2

# Or use Laravel WebSockets
BROADCAST_DRIVER=socket.io
LARAVEL_WEBSOCKETS_SSL_LOCAL_CERT=/path/to/cert.pem
LARAVEL_WEBSOCKETS_SSL_LOCAL_PK=/path/to/key.pem
```

## Health Checks

### System Health Verification

```bash
# Run comprehensive health check
php artisan two-factor:health-check

# Check database connectivity
php artisan two-factor:check-database

# Verify cache functionality
php artisan two-factor:check-cache

# Test SMS/email providers
php artisan two-factor:check-providers

# Verify WebAuthn functionality
php artisan two-factor:check-webauthn
```

### Automated Health Monitoring

```bash
# Set up health check endpoint
echo "Route::get('/health/2fa', '\WebMonks\Laravel2FA\Http\Controllers\HealthController@check');" >> routes/web.php

# Configure monitoring alerts
php artisan two-factor:setup-monitoring \
  --slack-webhook="https://hooks.slack.com/your-webhook" \
  --email-alerts="admin@yourapp.com"
```

## Queue Configuration

### Set Up Queue Workers

```bash
# Install supervisor for process management
sudo apt-get install supervisor

# Create supervisor configuration
sudo tee /etc/supervisor/conf.d/laravel-2fa-worker.conf << EOF
[program:laravel-2fa-worker]
process_name=%(program_name)s_%(process_num)02d
command=php /path/to/your/app/artisan queue:work redis --sleep=3 --tries=3 --max-time=3600
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
user=www-data
numprocs=2
redirect_stderr=true
stdout_logfile=/var/log/laravel-2fa-worker.log
stopwaitsecs=3600
EOF

# Start queue workers
sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl start laravel-2fa-worker:*
```

## Performance Optimization

### Cache Configuration

```bash
# Configure Redis for caching
php artisan config:cache
php artisan route:cache
php artisan view:cache

# Set up 2FA specific caching
php artisan two-factor:optimize-cache
```

### Database Optimization

```bash
# Optimize database tables
php artisan two-factor:optimize-database

# Set up database connection pooling
php artisan two-factor:setup-db-pooling
```

## Post-Installation Verification

### Verification Checklist

```bash
# 1. Verify installation
php artisan two-factor:status

# 2. Test all 2FA methods
php artisan two-factor:test-methods

# 3. Check enterprise features
php artisan two-factor:check-enterprise

# 4. Verify dashboard access
curl -H "Accept: application/json" https://yourapp.com/2fa/analytics/health

# 5. Test WebAuthn functionality
php artisan two-factor:test-webauthn --user=1

# 6. Verify SSO integration
php artisan two-factor:test-sso --provider=azure-ad

# 7. Check multi-tenant functionality (if enabled)
php artisan tenant:list

# 8. Verify analytics are working
php artisan two-factor:analytics-status
```

### Load Testing

```bash
# Install load testing tools
composer require --dev webmonks/load-tester

# Run 2FA load tests
php artisan two-factor:load-test \
  --users=1000 \
  --concurrent=50 \
  --duration=300
```

## Troubleshooting

### Common Installation Issues

#### Issue: Composer Installation Fails
```bash
# Solution: Clear composer cache and retry
composer clear-cache
composer install --no-scripts
composer run-script post-autoload-dump
```

#### Issue: Migration Fails
```bash
# Solution: Check database permissions and run step by step
php artisan migrate:status
php artisan migrate --step
php artisan migrate:rollback --step=1
```

#### Issue: WebAuthn Not Working
```bash
# Solution: Verify HTTPS and certificates
php artisan two-factor:check-webauthn --debug
openssl s_client -connect yourapp.com:443 -servername yourapp.com
```

#### Issue: Analytics Dashboard Not Loading
```bash
# Solution: Check Node.js build and permissions
npm run production
php artisan storage:link
php artisan two-factor:check-assets
```

### Getting Help

#### Enterprise Support
- **Priority Support**: support@webmonks.in
- **Emergency Hotline**: +1-800-WEBMONKS
- **Slack Channel**: #enterprise-support

#### Documentation
- **Knowledge Base**: https://docs.webmonks.in/laravel-2fa
- **API Documentation**: https://api-docs.webmonks.in/laravel-2fa
- **Video Tutorials**: https://learn.webmonks.in/laravel-2fa

#### Community
- **GitHub Issues**: https://github.com/webmonks-technologies/laravel-2fa/issues
- **Stack Overflow**: Tag your questions with `laravel-2fa`
- **Discord Community**: https://discord.gg/webmonks

## Next Steps

After successful installation:

1. **Review [Configuration Guide](./configuration.md)** for detailed configuration options
2. **Read [Administrator Guide](./admin-guide.md)** for user management
3. **Explore [API Documentation](../api/README.md)** for integration
4. **Check [Security Best Practices](../best-practices/security.md)** for hardening
5. **Set up [Monitoring](../operations/monitoring.md)** for production readiness

---

**Installation Complete!** 🎉

Your Laravel 2FA Enterprise installation is now complete. Access your analytics dashboard at `/2fa/analytics` and start configuring 2FA for your users.

Need help? Contact our enterprise support team at support@webmonks.in