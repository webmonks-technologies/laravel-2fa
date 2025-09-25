# Laravel 2FA v1.1.0 Deployment Guide

This guide covers production deployment of Laravel 2FA v1.1.0, including server configuration, performance optimization, monitoring setup, and best practices.

## Table of Contents
- [Pre-Deployment Requirements](#pre-deployment-requirements)
- [Server Configuration](#server-configuration)
- [Production Installation](#production-installation)
- [Performance Optimization](#performance-optimization)
- [Security Hardening](#security-hardening)
- [Monitoring & Logging](#monitoring--logging)
- [Load Balancer Configuration](#load-balancer-configuration)
- [Container Deployment](#container-deployment)
- [CI/CD Integration](#cicd-integration)
- [Troubleshooting](#troubleshooting)

## Pre-Deployment Requirements

### System Requirements

#### Minimum Requirements
- **PHP**: 8.1+ (recommended: 8.2 or 8.3)
- **Laravel**: 10.0+ (supports 10.x, 11.x, 12.x)
- **Memory**: 512MB minimum (recommended: 1GB+)
- **Storage**: 100MB for package (additional space for logs/cache)

#### Database Support
- **MySQL**: 5.7+ or 8.0+
- **PostgreSQL**: 10.0+
- **SQLite**: 3.8.8+ (development only)
- **SQL Server**: 2017+ (via Laravel support)

#### Cache Drivers (Recommended)
- **Redis**: 5.0+ (recommended for production)
- **Memcached**: 1.5+
- **Database**: As fallback option

#### Queue Drivers (Recommended)
- **Redis**: For high-performance message queuing
- **Database**: For simple deployments
- **SQS/RabbitMQ**: For enterprise deployments

### External Service Requirements

#### SMS Providers
- **Twilio**: Account SID and Auth Token
- **Vonage**: API Key and Secret
- **AWS SNS**: Access Key ID and Secret Access Key

#### WhatsApp Providers
- **Twilio WhatsApp**: Approved WhatsApp Business Account
- **WhatsApp Business API**: Meta Business Account with approved WhatsApp Business API

#### Voice Call Providers
- **Twilio Voice**: Voice-enabled phone number

#### Push Notification Services
- **Firebase Cloud Messaging (FCM)**: Server Key and Project ID
- **Apple Push Notification Service (APNS)**: Key ID, Team ID, and P8 certificate

## Server Configuration

### Web Server Setup

#### Nginx Configuration

```nginx
# /etc/nginx/sites-available/laravel-2fa-app
server {
    listen 80;
    listen [::]:80;
    server_name your-domain.com;
    root /var/www/your-app/public;

    add_header X-Frame-Options "SAMEORIGIN";
    add_header X-Content-Type-Options "nosniff";

    # Laravel 2FA specific headers
    add_header X-XSS-Protection "1; mode=block";
    add_header Referrer-Policy "strict-origin-when-cross-origin";
    add_header Content-Security-Policy "default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline';";

    index index.php;

    charset utf-8;

    # Main application
    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    # 2FA specific routes (higher security)
    location ~ ^/(two-factor|2fa) {
        try_files $uri $uri/ /index.php?$query_string;

        # Rate limiting for 2FA routes
        limit_req zone=two_factor_zone burst=10 nodelay;

        # Additional security headers
        add_header X-Robots-Tag "noindex, nofollow";
        add_header Cache-Control "no-store, no-cache, must-revalidate";
    }

    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt  { access_log off; log_not_found off; }

    error_page 404 /index.php;

    location ~ \.php$ {
        fastcgi_pass unix:/var/run/php/php8.2-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;

        # 2FA performance optimization
        fastcgi_buffer_size 128k;
        fastcgi_buffers 4 256k;
        fastcgi_busy_buffers_size 256k;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}

# Rate limiting configuration
http {
    # 2FA specific rate limiting
    limit_req_zone $binary_remote_addr zone=two_factor_zone:10m rate=5r/m;
    limit_req_zone $binary_remote_addr zone=global_zone:10m rate=100r/m;
}
```

#### Apache Configuration

```apache
# .htaccess additions for Laravel 2FA
<IfModule mod_rewrite.c>
    RewriteEngine On

    # 2FA route protection
    RewriteCond %{REQUEST_URI} ^/(two-factor|2fa)
    RewriteRule ^(.*)$ - [E=TWOFACTOR:1]

    # Standard Laravel routes
    RewriteCond %{REQUEST_FILENAME} !-d
    RewriteCond %{REQUEST_FILENAME} !-f
    RewriteRule ^ index.php [L]
</IfModule>

# Security headers for 2FA
<IfModule mod_headers.c>
    # Standard security headers
    Header always set X-Content-Type-Options nosniff
    Header always set X-Frame-Options SAMEORIGIN
    Header always set X-XSS-Protection "1; mode=block"

    # 2FA specific headers
    <If "%{ENV:TWOFACTOR} == '1'">
        Header always set Cache-Control "no-store, no-cache, must-revalidate"
        Header always set X-Robots-Tag "noindex, nofollow"
    </If>
</IfModule>

# Rate limiting (requires mod_reqtimeout)
<IfModule mod_reqtimeout.c>
    RequestReadTimeout header=20-40,MinRate=500 body=20,MinRate=500
</IfModule>
```

### PHP Configuration

#### PHP-FPM Configuration

```ini
; /etc/php/8.2/fpm/pool.d/www.conf

[www]
user = www-data
group = www-data

; Laravel 2FA optimized settings
pm = dynamic
pm.max_children = 50
pm.start_servers = 10
pm.min_spare_servers = 5
pm.max_spare_servers = 20
pm.max_requests = 1000

; Memory settings for 2FA operations
php_admin_value[memory_limit] = 512M
php_admin_value[max_execution_time] = 60
php_admin_value[max_input_time] = 60

; File upload (for QR code generation)
php_admin_value[upload_max_filesize] = 10M
php_admin_value[post_max_size] = 10M

; Session security for 2FA
php_admin_value[session.cookie_httponly] = 1
php_admin_value[session.cookie_secure] = 1
php_admin_value[session.use_strict_mode] = 1

; SSL/TLS for external API calls
php_admin_value[openssl.cafile] = /etc/ssl/certs/ca-certificates.crt
```

#### PHP CLI Configuration

```ini
; /etc/php/8.2/cli/conf.d/99-laravel-2fa.ini

; Performance for queue workers
memory_limit = 512M
max_execution_time = 0

; Required extensions
extension=openssl
extension=curl
extension=json
extension=mbstring
extension=xml

; Redis support (if using Redis for caching/queues)
extension=redis

; Optional extensions for specific providers
; extension=gd  # For QR code generation
```

## Production Installation

### Step 1: Environment Setup

```bash
# Clone your application
git clone https://github.com/your-org/your-app.git /var/www/your-app
cd /var/www/your-app

# Set permissions
sudo chown -R www-data:www-data /var/www/your-app
sudo chmod -R 755 /var/www/your-app
sudo chmod -R 775 /var/www/your-app/storage /var/www/your-app/bootstrap/cache
```

### Step 2: Install Dependencies

```bash
# Install Composer dependencies (production)
composer install --no-dev --optimize-autoloader

# Install Laravel 2FA with production dependencies
composer require webmonks/laravel-2fa

# Install optional providers as needed
composer require twilio/sdk          # For SMS/WhatsApp/Voice
composer require vonage/client       # For Vonage SMS
composer require aws/aws-sdk-php     # For AWS SNS
```

### Step 3: Production Configuration

```env
# .env.production

# Application
APP_NAME="Your App"
APP_ENV=production
APP_KEY=base64:your-generated-key
APP_DEBUG=false
APP_URL=https://your-domain.com

# Database
DB_CONNECTION=mysql
DB_HOST=your-db-host
DB_PORT=3306
DB_DATABASE=your_database
DB_USERNAME=your_username
DB_PASSWORD=your_secure_password

# Cache & Session (Redis recommended)
CACHE_DRIVER=redis
SESSION_DRIVER=redis
QUEUE_CONNECTION=redis

REDIS_HOST=your-redis-host
REDIS_PASSWORD=your-redis-password
REDIS_PORT=6379

# Laravel 2FA Core Configuration
TWO_FACTOR_ENABLED=true
TWO_FACTOR_EMAIL_ENABLED=true
TWO_FACTOR_SMS_ENABLED=true
TWO_FACTOR_TOTP_ENABLED=true
TWO_FACTOR_RECOVERY_CODES_ENABLED=true

# Performance Optimization
TWO_FACTOR_CACHE_ENABLED=true
TWO_FACTOR_CIRCUIT_BREAKER_ENABLED=true
TWO_FACTOR_BATCH_ENABLED=true
TWO_FACTOR_CONNECTION_POOLING_ENABLED=true
TWO_FACTOR_MONITORING_ENABLED=true

# SMS Providers
TWILIO_SID=your_account_sid
TWILIO_TOKEN=your_auth_token
TWILIO_FROM=+1234567890

# WhatsApp (Optional)
TWO_FACTOR_WHATSAPP_ENABLED=false
TWILIO_WHATSAPP_FROM=whatsapp:+14155238886

# Voice Calls (Optional)
TWO_FACTOR_VOICE_ENABLED=false
TWILIO_VOICE_FROM=+1234567890
TWO_FACTOR_VOICE_LANGUAGE=en-US

# Push Notifications (Optional)
TWO_FACTOR_PUSH_ENABLED=false
FCM_SERVER_KEY=your_server_key
FCM_PROJECT_ID=your_project_id

# Fallback Configuration
TWO_FACTOR_SMS_FALLBACK_DRIVERS=vonage,aws-sns
VONAGE_API_KEY=your_api_key
VONAGE_API_SECRET=your_api_secret

# Security
TWO_FACTOR_RATE_LIMIT_ENABLED=true
TWO_FACTOR_RATE_LIMIT_MAX_ATTEMPTS=5
TWO_FACTOR_RATE_LIMIT_DECAY_MINUTES=15
TWO_FACTOR_DEVICE_TRUST_DAYS=30
TWO_FACTOR_ENCRYPTION_ENABLED=true

# Logging
TWO_FACTOR_LOGGING_ENABLED=true
TWO_FACTOR_LOG_CHANNEL=stack
LOG_CHANNEL=stack
LOG_LEVEL=info

# Mail (for Email OTP)
MAIL_MAILER=smtp
MAIL_HOST=your-smtp-host
MAIL_PORT=587
MAIL_USERNAME=your-smtp-username
MAIL_PASSWORD=your-smtp-password
MAIL_ENCRYPTION=tls
```

### Step 4: Application Deployment

```bash
# Generate application key
php artisan key:generate

# Install Laravel 2FA
php artisan two-factor:install

# Run database migrations
php artisan migrate --force

# Optimize application for production
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache

# Create symbolic links
php artisan storage:link

# Set final permissions
sudo chown -R www-data:www-data /var/www/your-app
```

### Step 5: Queue Workers Setup

```bash
# Create systemd service for queue workers
sudo nano /etc/systemd/system/laravel-worker.service
```

```ini
[Unit]
Description=Laravel Queue Worker
After=network.target

[Service]
User=www-data
Group=www-data
Restart=always
ExecStart=/usr/bin/php /var/www/your-app/artisan queue:work redis --sleep=3 --tries=3 --max-time=3600
RestartSec=10

# Laravel 2FA specific environment
Environment=APP_ENV=production
Environment=TWO_FACTOR_QUEUE_ENABLED=true

[Install]
WantedBy=multi-user.target
```

```bash
# Enable and start the service
sudo systemctl enable laravel-worker
sudo systemctl start laravel-worker
sudo systemctl status laravel-worker
```

### Step 6: Task Scheduler Setup

```bash
# Add Laravel scheduler to crontab
sudo crontab -e
```

```cron
# Laravel Task Scheduler (includes 2FA cleanup tasks)
* * * * * cd /var/www/your-app && php artisan schedule:run >> /dev/null 2>&1
```

## Performance Optimization

### Redis Configuration

```redis
# /etc/redis/redis.conf

# Memory optimization for 2FA caching
maxmemory 512mb
maxmemory-policy allkeys-lru

# Persistence (adjust based on needs)
save 900 1
save 300 10
save 60 10000

# Network
timeout 300
tcp-keepalive 300

# Security
requirepass your-secure-redis-password
rename-command FLUSHDB ""
rename-command FLUSHALL ""
rename-command DEBUG ""
```

### Application Performance

```php
// config/two-factor.php production optimizations

return [
    // ... other config

    'performance' => [
        // Enable all performance features
        'caching' => [
            'enabled' => true,
            'driver' => 'redis',
            'ttl' => [
                'provider_config' => 3600,    // 1 hour
                'phone_validation' => 300,    // 5 minutes
                'template' => 3600,           // 1 hour
                'metrics' => 300,             // 5 minutes
            ],
        ],

        'circuit_breaker' => [
            'enabled' => true,
            'failure_threshold' => 5,
            'timeout_seconds' => 300,
            'recovery_timeout' => 600,
        ],

        'batch_processing' => [
            'enabled' => true,
            'default_size' => 10,
            'max_size' => 50,              // Smaller than development
            'timeout' => 30,               // 30 seconds timeout
        ],

        'connection_pooling' => [
            'enabled' => true,
            'max_connections' => 10,
            'idle_timeout' => 60,
        ],
    ],

    // Rate limiting for production
    'rate_limiting' => [
        'global' => [
            'max_attempts' => 1000,
            'decay_minutes' => 60,
        ],
        'per_user' => [
            'max_attempts' => 10,
            'decay_minutes' => 60,
        ],
        'per_ip' => [
            'max_attempts' => 50,
            'decay_minutes' => 60,
        ],
        'per_phone' => [
            'max_attempts' => 10,
            'decay_minutes' => 60,
        ],
    ],
];
```

### Database Optimization

```sql
-- Production database indexes for Laravel 2FA
CREATE INDEX CONCURRENTLY idx_two_factor_auth_user_method ON two_factor_auth(user_id, user_type, method);
CREATE INDEX CONCURRENTLY idx_two_factor_auth_expires_at ON two_factor_auth(expires_at) WHERE expires_at IS NOT NULL;
CREATE INDEX CONCURRENTLY idx_two_factor_auth_created_at ON two_factor_auth(created_at);
CREATE INDEX CONCURRENTLY idx_two_factor_auth_verified_at ON two_factor_auth(verified_at) WHERE verified_at IS NOT NULL;

-- Push devices indexes
CREATE INDEX CONCURRENTLY idx_push_devices_user_active ON two_factor_push_devices(user_id, user_type, is_active);
CREATE INDEX CONCURRENTLY idx_push_devices_token_hash ON two_factor_push_devices USING hash(device_token);

-- Metrics indexes for reporting
CREATE INDEX CONCURRENTLY idx_metrics_provider_success_time ON two_factor_metrics(provider, success, created_at);

-- Cleanup old records regularly
CREATE EVENT IF NOT EXISTS cleanup_expired_2fa_codes
ON SCHEDULE EVERY 1 HOUR
DO
DELETE FROM two_factor_auth WHERE expires_at < NOW() - INTERVAL 1 DAY;
```

## Security Hardening

### Application Security

```php
// config/two-factor.php security settings

return [
    // ... other config

    'security' => [
        // Encryption
        'encryption' => [
            'enabled' => true,
            'cipher' => 'AES-256-GCM',      // Strong encryption
            'key_rotation' => 86400,        // Daily key rotation
        ],

        // Rate limiting (stricter for production)
        'rate_limiting' => [
            'enabled' => true,
            'strict_mode' => true,          // Enable strict mode
            'ban_duration' => 1800,         // 30 minutes ban
        ],

        // Device trust
        'device_trust' => [
            'enabled' => true,
            'max_devices' => 5,             // Limit trusted devices
            'fingerprint_validation' => true,
            'location_validation' => true,
        ],

        // Audit logging
        'audit' => [
            'enabled' => true,
            'log_all_attempts' => true,
            'log_ip_addresses' => true,
            'log_user_agents' => true,
            'retention_days' => 90,
        ],

        // Session security
        'session' => [
            'strict_mode' => true,
            'regenerate_on_auth' => true,
            'timeout_minutes' => 30,
        ],
    ],
];
```

### Firewall Configuration

```bash
# UFW firewall rules for Laravel 2FA app
sudo ufw default deny incoming
sudo ufw default allow outgoing

# Web server
sudo ufw allow 'Nginx Full'
sudo ufw allow ssh

# Database (restrict to application server)
sudo ufw allow from YOUR_APP_SERVER_IP to any port 3306

# Redis (restrict to application server)
sudo ufw allow from YOUR_APP_SERVER_IP to any port 6379

# Rate limiting at firewall level
sudo ufw limit ssh
sudo ufw limit 'Nginx Full'

sudo ufw enable
```

### SSL/TLS Configuration

```nginx
# SSL/TLS configuration for 2FA security
server {
    listen 443 ssl http2;
    listen [::]:443 ssl http2;
    server_name your-domain.com;

    # SSL certificates
    ssl_certificate /path/to/your/certificate.crt;
    ssl_certificate_key /path/to/your/private.key;

    # SSL configuration
    ssl_protocols TLSv1.2 TLSv1.3;
    ssl_ciphers ECDHE-RSA-AES128-GCM-SHA256:ECDHE-RSA-AES256-GCM-SHA384;
    ssl_prefer_server_ciphers off;

    # HSTS
    add_header Strict-Transport-Security "max-age=63072000" always;

    # Security headers for 2FA
    add_header X-Frame-Options DENY always;
    add_header X-Content-Type-Options nosniff always;
    add_header X-XSS-Protection "1; mode=block" always;
    add_header Referrer-Policy "strict-origin-when-cross-origin" always;

    # CSP for 2FA security
    add_header Content-Security-Policy "default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval'; style-src 'self' 'unsafe-inline'; img-src 'self' data: https:; connect-src 'self'; font-src 'self'; object-src 'none'; media-src 'self'; child-src 'none';" always;

    # Rest of your configuration...
}
```

## Monitoring & Logging

### Application Monitoring

```php
// config/logging.php - 2FA specific logging

'channels' => [
    // ... existing channels

    'two_factor' => [
        'driver' => 'daily',
        'path' => storage_path('logs/two-factor.log'),
        'level' => env('LOG_LEVEL', 'info'),
        'days' => 14,
        'replace_placeholders' => true,
    ],

    'two_factor_security' => [
        'driver' => 'daily',
        'path' => storage_path('logs/two-factor-security.log'),
        'level' => 'warning',
        'days' => 30,
        'replace_placeholders' => true,
    ],

    'two_factor_performance' => [
        'driver' => 'daily',
        'path' => storage_path('logs/two-factor-performance.log'),
        'level' => 'info',
        'days' => 7,
        'replace_placeholders' => true,
    ],
],
```

### Metrics Collection

```php
// Custom metrics collection for monitoring

use Illuminate\Console\Command;
use WebMonks\Laravel2FA\Facades\TwoFactor;

class CollectTwoFactorMetrics extends Command
{
    protected $signature = 'two-factor:collect-metrics';
    protected $description = 'Collect 2FA performance and usage metrics';

    public function handle()
    {
        $metrics = [
            'active_users' => TwoFactor::getActiveUsersCount(),
            'success_rate' => TwoFactor::getSuccessRate('last_24_hours'),
            'provider_performance' => TwoFactor::getProviderPerformance(),
            'fallback_usage' => TwoFactor::getFallbackStats(),
            'security_events' => TwoFactor::getSecurityEventCount('last_24_hours'),
        ];

        // Send to monitoring system (e.g., DataDog, New Relic, CloudWatch)
        $this->sendToMonitoringSystem($metrics);

        $this->info('Metrics collected successfully');
    }
}
```

### Log Rotation

```bash
# /etc/logrotate.d/laravel-2fa

/var/www/your-app/storage/logs/two-factor*.log {
    daily
    missingok
    rotate 30
    compress
    delaycompress
    notifempty
    sharedscripts
    postrotate
        systemctl reload php8.2-fpm
    endscript
}
```

### Health Checks

```php
// Create health check endpoint
Route::get('/health/two-factor', function () {
    $checks = [
        'database' => TwoFactor::testDatabaseConnection(),
        'redis' => TwoFactor::testRedisConnection(),
        'sms_provider' => TwoFactor::testSmsProvider(),
        'email_provider' => TwoFactor::testEmailProvider(),
        'circuit_breakers' => TwoFactor::getCircuitBreakerStatus(),
    ];

    $healthy = collect($checks)->every(fn($status) => $status === true);

    return response()->json([
        'status' => $healthy ? 'healthy' : 'unhealthy',
        'checks' => $checks,
        'timestamp' => now()->toISOString(),
    ], $healthy ? 200 : 503);
});
```

## Load Balancer Configuration

### Nginx Load Balancer

```nginx
# /etc/nginx/conf.d/load-balancer.conf

upstream laravel_app {
    # Application servers
    server 10.0.1.10:80 weight=3 max_fails=3 fail_timeout=30s;
    server 10.0.1.11:80 weight=3 max_fails=3 fail_timeout=30s;
    server 10.0.1.12:80 weight=2 max_fails=3 fail_timeout=30s;

    # Session persistence for 2FA flows
    ip_hash;
}

server {
    listen 80;
    server_name your-domain.com;

    # Rate limiting
    limit_req_zone $binary_remote_addr zone=login:10m rate=5r/m;
    limit_req_zone $binary_remote_addr zone=two_factor:10m rate=10r/m;

    location / {
        proxy_pass http://laravel_app;
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;

        # 2FA specific headers
        proxy_set_header X-2FA-Load-Balancer "true";
        proxy_set_header X-2FA-Server-Id $upstream_addr;
    }

    # 2FA specific routes with enhanced security
    location ~ ^/(two-factor|2fa) {
        limit_req zone=two_factor burst=5 nodelay;

        proxy_pass http://laravel_app;
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;

        # Enhanced security for 2FA routes
        proxy_set_header X-2FA-Secure-Route "true";

        # Longer timeout for 2FA operations
        proxy_connect_timeout 10s;
        proxy_send_timeout 30s;
        proxy_read_timeout 30s;
    }

    # Health check endpoint
    location /health {
        access_log off;
        proxy_pass http://laravel_app;
    }
}
```

### Session Storage Considerations

```php
// For load-balanced environments, use Redis for sessions

// config/session.php
return [
    'driver' => env('SESSION_DRIVER', 'redis'),
    'connection' => env('SESSION_CONNECTION', 'default'),

    // 2FA specific session settings
    'lifetime' => env('SESSION_LIFETIME', 120),
    'expire_on_close' => true,
    'encrypt' => true,
    'files' => storage_path('framework/sessions'),
    'connection' => 'session',
    'table' => 'sessions',
    'store' => null,
    'lottery' => [2, 100],
    'cookie' => env('SESSION_COOKIE', Str::slug(env('APP_NAME', 'laravel'), '_').'_session'),
    'path' => '/',
    'domain' => env('SESSION_DOMAIN'),
    'secure' => env('SESSION_SECURE_COOKIE', true), // Force HTTPS
    'http_only' => true,
    'same_site' => 'lax',
];
```

## Container Deployment

### Docker Configuration

```dockerfile
# Dockerfile for Laravel 2FA application

FROM php:8.2-fpm-alpine

# Install system dependencies
RUN apk add --no-cache \
    nginx \
    supervisor \
    curl \
    zip \
    unzip \
    git \
    redis

# Install PHP extensions
RUN docker-php-ext-install \
    pdo_mysql \
    bcmath \
    sockets \
    pcntl

# Install Redis extension
RUN pecl install redis && docker-php-ext-enable redis

# Install Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# Set working directory
WORKDIR /var/www/html

# Copy application
COPY . .

# Install dependencies
RUN composer install --no-dev --optimize-autoloader --no-interaction

# Laravel 2FA optimization
RUN php artisan config:cache && \
    php artisan route:cache && \
    php artisan view:cache && \
    php artisan event:cache

# Set permissions
RUN chown -R www-data:www-data /var/www/html && \
    chmod -R 755 /var/www/html && \
    chmod -R 775 /var/www/html/storage /var/www/html/bootstrap/cache

# Copy configuration files
COPY docker/nginx.conf /etc/nginx/nginx.conf
COPY docker/supervisord.conf /etc/supervisor/conf.d/supervisord.conf
COPY docker/php.ini /usr/local/etc/php/php.ini

EXPOSE 80

CMD ["/usr/bin/supervisord", "-c", "/etc/supervisor/conf.d/supervisord.conf"]
```

### Docker Compose

```yaml
# docker-compose.production.yml

version: '3.8'

services:
  app:
    build:
      context: .
      dockerfile: Dockerfile
    image: your-app:laravel-2fa-v1.1
    container_name: laravel-2fa-app
    restart: unless-stopped
    depends_on:
      - mysql
      - redis
    environment:
      - APP_ENV=production
      - TWO_FACTOR_CACHE_DRIVER=redis
      - TWO_FACTOR_QUEUE_CONNECTION=redis
    networks:
      - laravel-2fa-network
    volumes:
      - ./storage/logs:/var/www/html/storage/logs

  nginx:
    image: nginx:alpine
    container_name: laravel-2fa-nginx
    restart: unless-stopped
    ports:
      - "80:80"
      - "443:443"
    volumes:
      - ./docker/nginx/production.conf:/etc/nginx/conf.d/default.conf
      - ./ssl:/etc/nginx/ssl
    depends_on:
      - app
    networks:
      - laravel-2fa-network

  mysql:
    image: mysql:8.0
    container_name: laravel-2fa-mysql
    restart: unless-stopped
    environment:
      MYSQL_ROOT_PASSWORD: ${DB_ROOT_PASSWORD}
      MYSQL_DATABASE: ${DB_DATABASE}
      MYSQL_USER: ${DB_USERNAME}
      MYSQL_PASSWORD: ${DB_PASSWORD}
    volumes:
      - mysql_data:/var/lib/mysql
      - ./docker/mysql/my.cnf:/etc/mysql/my.cnf
    networks:
      - laravel-2fa-network

  redis:
    image: redis:7-alpine
    container_name: laravel-2fa-redis
    restart: unless-stopped
    command: redis-server --requirepass ${REDIS_PASSWORD}
    volumes:
      - redis_data:/data
    networks:
      - laravel-2fa-network

  queue-worker:
    image: your-app:laravel-2fa-v1.1
    container_name: laravel-2fa-queue
    restart: unless-stopped
    command: php artisan queue:work redis --sleep=3 --tries=3 --max-time=3600
    depends_on:
      - mysql
      - redis
    environment:
      - APP_ENV=production
    networks:
      - laravel-2fa-network

  scheduler:
    image: your-app:laravel-2fa-v1.1
    container_name: laravel-2fa-scheduler
    restart: unless-stopped
    command: /bin/sh -c "while true; do php artisan schedule:run; sleep 60; done"
    depends_on:
      - mysql
      - redis
    environment:
      - APP_ENV=production
    networks:
      - laravel-2fa-network

volumes:
  mysql_data:
  redis_data:

networks:
  laravel-2fa-network:
    driver: bridge
```

### Kubernetes Deployment

```yaml
# kubernetes/deployment.yaml

apiVersion: apps/v1
kind: Deployment
metadata:
  name: laravel-2fa-app
  labels:
    app: laravel-2fa
spec:
  replicas: 3
  selector:
    matchLabels:
      app: laravel-2fa
  template:
    metadata:
      labels:
        app: laravel-2fa
    spec:
      containers:
      - name: laravel-2fa
        image: your-registry/laravel-2fa:v1.1.0
        ports:
        - containerPort: 80
        env:
        - name: APP_ENV
          value: "production"
        - name: DB_HOST
          value: "mysql-service"
        - name: REDIS_HOST
          value: "redis-service"
        - name: TWO_FACTOR_CACHE_ENABLED
          value: "true"
        volumeMounts:
        - name: storage
          mountPath: /var/www/html/storage
        resources:
          requests:
            memory: "256Mi"
            cpu: "250m"
          limits:
            memory: "512Mi"
            cpu: "500m"
        livenessProbe:
          httpGet:
            path: /health/two-factor
            port: 80
          initialDelaySeconds: 30
          periodSeconds: 30
        readinessProbe:
          httpGet:
            path: /health/two-factor
            port: 80
          initialDelaySeconds: 5
          periodSeconds: 10
      volumes:
      - name: storage
        persistentVolumeClaim:
          claimName: laravel-2fa-storage

---
apiVersion: v1
kind: Service
metadata:
  name: laravel-2fa-service
spec:
  selector:
    app: laravel-2fa
  ports:
  - protocol: TCP
    port: 80
    targetPort: 80
  type: LoadBalancer
```

## CI/CD Integration

### GitHub Actions

```yaml
# .github/workflows/deploy-production.yml

name: Deploy Laravel 2FA to Production

on:
  push:
    tags:
      - 'v*'

jobs:
  test:
    runs-on: ubuntu-latest

    services:
      mysql:
        image: mysql:8.0
        env:
          MYSQL_ROOT_PASSWORD: root
          MYSQL_DATABASE: laravel_2fa_test
        options: >-
          --health-cmd="mysqladmin ping"
          --health-interval=10s
          --health-timeout=5s
          --health-retries=3

      redis:
        image: redis:7-alpine
        options: >-
          --health-cmd="redis-cli ping"
          --health-interval=10s
          --health-timeout=5s
          --health-retries=3

    steps:
    - uses: actions/checkout@v4

    - name: Setup PHP
      uses: shivammathur/setup-php@v2
      with:
        php-version: 8.2
        extensions: mbstring, xml, ctype, iconv, intl, pdo_mysql, redis

    - name: Install Composer dependencies
      run: composer install --no-dev --optimize-autoloader

    - name: Create testing environment
      run: |
        cp .env.testing .env
        php artisan key:generate

    - name: Run Laravel 2FA tests
      run: ./vendor/bin/pest --coverage

  build-and-deploy:
    needs: test
    runs-on: ubuntu-latest

    steps:
    - uses: actions/checkout@v4

    - name: Build Docker image
      run: |
        docker build -t ${{ secrets.DOCKER_REGISTRY }}/laravel-2fa:${{ github.ref_name }} .

    - name: Push to registry
      run: |
        echo ${{ secrets.DOCKER_PASSWORD }} | docker login ${{ secrets.DOCKER_REGISTRY }} -u ${{ secrets.DOCKER_USERNAME }} --password-stdin
        docker push ${{ secrets.DOCKER_REGISTRY }}/laravel-2fa:${{ github.ref_name }}

    - name: Deploy to production
      run: |
        # Deploy using your preferred method (Kubernetes, Docker Swarm, etc.)
        kubectl set image deployment/laravel-2fa-app laravel-2fa=${{ secrets.DOCKER_REGISTRY }}/laravel-2fa:${{ github.ref_name }}
        kubectl rollout status deployment/laravel-2fa-app
```

### GitLab CI/CD

```yaml
# .gitlab-ci.yml

stages:
  - test
  - build
  - deploy

variables:
  MYSQL_ROOT_PASSWORD: root
  MYSQL_DATABASE: laravel_2fa_test
  REDIS_URL: redis://redis:6379

test:
  stage: test
  image: php:8.2-fpm

  services:
    - mysql:8.0
    - redis:7-alpine

  before_script:
    - apt-get update -yqq
    - apt-get install -yqq git curl libzip-dev zip
    - docker-php-ext-install pdo_mysql zip
    - pecl install redis && docker-php-ext-enable redis
    - curl -sS https://getcomposer.org/installer | php
    - php composer.phar install --no-dev --optimize-autoloader
    - cp .env.testing .env
    - php artisan key:generate

  script:
    - ./vendor/bin/pest --coverage

  artifacts:
    reports:
      coverage_report:
        coverage_format: cobertura
        path: coverage.xml

build:
  stage: build
  image: docker:latest
  services:
    - docker:dind

  script:
    - docker build -t $CI_REGISTRY_IMAGE/laravel-2fa:$CI_COMMIT_TAG .
    - docker login -u $CI_REGISTRY_USER -p $CI_REGISTRY_PASSWORD $CI_REGISTRY
    - docker push $CI_REGISTRY_IMAGE/laravel-2fa:$CI_COMMIT_TAG

  only:
    - tags

deploy:production:
  stage: deploy
  image: bitnami/kubectl:latest

  script:
    - kubectl config use-context $KUBE_CONTEXT
    - kubectl set image deployment/laravel-2fa-app laravel-2fa=$CI_REGISTRY_IMAGE/laravel-2fa:$CI_COMMIT_TAG
    - kubectl rollout status deployment/laravel-2fa-app

  environment:
    name: production
    url: https://your-domain.com

  only:
    - tags
  when: manual
```

## Troubleshooting

### Common Production Issues

#### High Memory Usage

```bash
# Check memory usage
free -h
top -p $(pgrep php-fpm)

# Laravel 2FA specific memory debugging
php artisan two-factor:debug-memory

# Solutions:
# 1. Increase PHP memory limit
# 2. Enable memory optimization
echo "TWO_FACTOR_MEMORY_OPTIMIZATION=true" >> .env

# 3. Optimize queue workers
php artisan queue:restart
```

#### Slow Response Times

```bash
# Check response times
curl -w "@curl-format.txt" -o /dev/null -s "https://your-domain.com/two-factor/challenge"

# Laravel 2FA performance debugging
php artisan two-factor:performance-check

# Solutions:
# 1. Enable Redis caching
echo "TWO_FACTOR_CACHE_DRIVER=redis" >> .env

# 2. Enable circuit breaker
echo "TWO_FACTOR_CIRCUIT_BREAKER_ENABLED=true" >> .env

# 3. Optimize database
php artisan two-factor:optimize-database
```

#### Provider Connection Issues

```bash
# Test all providers
php artisan two-factor:test-providers

# Check specific provider
php artisan two-factor:test-provider twilio
php artisan two-factor:test-provider vonage
php artisan two-factor:test-provider fcm

# Solutions:
# 1. Check firewall rules
sudo ufw status

# 2. Test network connectivity
curl -I https://api.twilio.com
curl -I https://rest.nexmo.com
curl -I https://fcm.googleapis.com

# 3. Enable fallback providers
echo "TWO_FACTOR_SMS_FALLBACK_DRIVERS=vonage,aws-sns" >> .env
```

#### Queue Processing Issues

```bash
# Check queue status
php artisan queue:monitor
php artisan horizon:status  # If using Horizon

# Restart queue workers
sudo systemctl restart laravel-worker
php artisan queue:restart

# Clear failed jobs
php artisan queue:failed
php artisan queue:flush
```

### Monitoring Commands

```bash
# Performance monitoring
php artisan two-factor:performance-report
php artisan two-factor:provider-stats
php artisan two-factor:security-summary

# Health checks
php artisan two-factor:health-check
php artisan two-factor:connectivity-test

# Maintenance
php artisan two-factor:cleanup-expired
php artisan two-factor:optimize-metrics
```

### Production Checklist

- [ ] **Environment configured** with production settings
- [ ] **SSL/TLS certificates** installed and configured
- [ ] **Database optimized** with proper indexes
- [ ] **Redis/Cache** configured and tested
- [ ] **Queue workers** running and monitored
- [ ] **Rate limiting** configured appropriately
- [ ] **Monitoring** and logging enabled
- [ ] **Backups** configured and tested
- [ ] **Security hardening** applied
- [ ] **Load balancing** configured (if applicable)
- [ ] **CI/CD pipeline** tested and working
- [ ] **Health checks** responding correctly
- [ ] **Performance testing** completed
- [ ] **Documentation** updated for operations team

---

This deployment guide covers comprehensive production deployment of Laravel 2FA v1.1.0. For specific environment questions or issues, consult the troubleshooting section or contact support.