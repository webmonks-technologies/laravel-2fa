# Production Deployment Guide

Complete production deployment guide for Laravel 2FA v1.2 Enterprise, covering infrastructure setup, deployment strategies, and operational procedures.

## Table of Contents

- [Architecture Overview](#architecture-overview)
- [Infrastructure Requirements](#infrastructure-requirements)
- [Deployment Strategies](#deployment-strategies)
- [Container Deployment](#container-deployment)
- [Load Balancing](#load-balancing)
- [Database Configuration](#database-configuration)
- [Security Hardening](#security-hardening)
- [Monitoring & Alerting](#monitoring--alerting)
- [Backup & Recovery](#backup--recovery)
- [Performance Optimization](#performance-optimization)

## Architecture Overview

### High-Level Architecture

```
┌─────────────────┐    ┌─────────────────┐    ┌─────────────────┐
│   Load Balancer │    │   Application   │    │    Database     │
│   (HAProxy/     │────│    Servers      │────│   (Primary/     │
│    Nginx)       │    │  (Laravel 2FA)  │    │    Replica)     │
└─────────────────┘    └─────────────────┘    └─────────────────┘
          │                       │                       │
          │                       │                       │
┌─────────────────┐    ┌─────────────────┐    ┌─────────────────┐
│      CDN        │    │     Cache       │    │    Storage      │
│   (CloudFlare)  │    │    (Redis)      │    │   (S3/MinIO)    │
└─────────────────┘    └─────────────────┘    └─────────────────┘
          │                       │                       │
          │                       │                       │
┌─────────────────┐    ┌─────────────────┐    ┌─────────────────┐
│   Monitoring    │    │     Queue       │    │      SMS        │
│  (Prometheus/   │    │   (Redis/       │    │   Providers     │
│   Grafana)      │    │   RabbitMQ)     │    │ (Twilio/Vonage) │
└─────────────────┘    └─────────────────┘    └─────────────────┘
```

### Deployment Environments

```yaml
environments:
  development:
    instances: 1
    resources:
      cpu: 1
      memory: 2GB
      storage: 20GB
    features:
      - Basic 2FA methods
      - Local database
      - File-based cache

  staging:
    instances: 2
    resources:
      cpu: 2
      memory: 4GB
      storage: 50GB
    features:
      - All 2FA methods
      - Replica database
      - Redis cache
      - Basic monitoring

  production:
    instances: 3+
    resources:
      cpu: 4+
      memory: 8GB+
      storage: 100GB+
    features:
      - All enterprise features
      - HA database cluster
      - Redis cluster
      - Full monitoring
      - Automated backups
```

## Infrastructure Requirements

### Server Specifications

#### Application Servers

```yaml
production_app_server:
  cpu: 4 cores (8 threads)
  memory: 8GB RAM
  storage: 100GB SSD
  network: 1Gbps
  os: Ubuntu 22.04 LTS
  software:
    - PHP 8.1+
    - Nginx 1.20+
    - Node.js 18+
    - Supervisor
    - Redis client
```

#### Database Servers

```yaml
production_db_server:
  cpu: 8 cores (16 threads)
  memory: 32GB RAM
  storage: 500GB NVMe SSD
  network: 10Gbps
  os: Ubuntu 22.04 LTS
  software:
    - MySQL 8.0+ / PostgreSQL 14+
    - Automated backups
    - Monitoring agents
```

#### Cache/Queue Servers

```yaml
production_cache_server:
  cpu: 4 cores
  memory: 16GB RAM
  storage: 100GB SSD
  network: 1Gbps
  software:
    - Redis 7.0+
    - Redis Sentinel (HA)
    - Monitoring agents
```

### Network Configuration

```bash
# Network topology
production_network:
  vpc_cidr: 10.0.0.0/16
  subnets:
    public:
      - 10.0.1.0/24  # Load balancers
      - 10.0.2.0/24  # NAT gateways
    private:
      - 10.0.10.0/24 # Application servers
      - 10.0.20.0/24 # Database servers
      - 10.0.30.0/24 # Cache/queue servers
  security_groups:
    load_balancer:
      - 80/tcp from 0.0.0.0/0
      - 443/tcp from 0.0.0.0/0
    application:
      - 8080/tcp from load_balancer
      - 22/tcp from bastion
    database:
      - 3306/tcp from application
      - 22/tcp from bastion
```

## Deployment Strategies

### Blue-Green Deployment

```yaml
# deployment/blue-green.yml
version: '3.8'

services:
  app-blue:
    image: laravel-2fa:${BLUE_VERSION}
    environment:
      - APP_ENV=production
      - DB_CONNECTION=mysql
      - CACHE_DRIVER=redis
    networks:
      - blue-network
    volumes:
      - blue-storage:/app/storage
    deploy:
      replicas: 3
      resources:
        limits:
          cpus: '2'
          memory: 4G

  app-green:
    image: laravel-2fa:${GREEN_VERSION}
    environment:
      - APP_ENV=production
      - DB_CONNECTION=mysql
      - CACHE_DRIVER=redis
    networks:
      - green-network
    volumes:
      - green-storage:/app/storage
    deploy:
      replicas: 3
      resources:
        limits:
          cpus: '2'
          memory: 4G

  load-balancer:
    image: nginx:alpine
    ports:
      - "80:80"
      - "443:443"
    volumes:
      - ./nginx.conf:/etc/nginx/nginx.conf
    environment:
      - ACTIVE_ENV=${ACTIVE_ENV}
```

### Rolling Deployment

```bash
#!/bin/bash
# deploy-rolling.sh

set -e

VERSION=$1
REPLICAS=3

echo "Starting rolling deployment to version $VERSION"

for i in $(seq 1 $REPLICAS); do
    echo "Updating replica $i/$REPLICAS"

    # Remove from load balancer
    docker service update --replicas-max-per-node 0 laravel-2fa_app_$i

    # Wait for health check
    sleep 30

    # Update container
    docker service update --image laravel-2fa:$VERSION laravel-2fa_app_$i

    # Re-add to load balancer
    docker service update --replicas-max-per-node 1 laravel-2fa_app_$i

    # Health check
    if ! curl -f http://app-$i:8080/health/2fa; then
        echo "Health check failed for replica $i"
        exit 1
    fi

    echo "Replica $i updated successfully"
done

echo "Rolling deployment completed"
```

### Canary Deployment

```yaml
# k8s/canary-deployment.yml
apiVersion: argoproj.io/v1alpha1
kind: Rollout
metadata:
  name: laravel-2fa-rollout
spec:
  replicas: 5
  strategy:
    canary:
      steps:
      - setWeight: 10
      - pause: {duration: 2m}
      - setWeight: 20
      - pause: {duration: 5m}
      - setWeight: 50
      - pause: {duration: 10m}
      - setWeight: 100
      canaryService: laravel-2fa-canary
      stableService: laravel-2fa-stable
      trafficRouting:
        nginx:
          stableIngress: laravel-2fa-stable
          canaryIngress: laravel-2fa-canary
  selector:
    matchLabels:
      app: laravel-2fa
  template:
    metadata:
      labels:
        app: laravel-2fa
    spec:
      containers:
      - name: app
        image: laravel-2fa:latest
        resources:
          requests:
            memory: "512Mi"
            cpu: "500m"
          limits:
            memory: "1Gi"
            cpu: "1000m"
        env:
        - name: APP_ENV
          value: production
        livenessProbe:
          httpGet:
            path: /health/2fa
            port: 8080
          initialDelaySeconds: 30
          periodSeconds: 10
```

## Container Deployment

### Docker Configuration

```dockerfile
# Production Dockerfile
FROM php:8.2-fpm-alpine

# Install system dependencies
RUN apk add --no-cache \
    nginx \
    supervisor \
    redis \
    nodejs \
    npm \
    git \
    unzip \
    curl \
    libzip-dev \
    libpng-dev \
    libjpeg-turbo-dev \
    freetype-dev

# Install PHP extensions
RUN docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j$(nproc) \
        pdo_mysql \
        pdo_pgsql \
        zip \
        gd \
        bcmath \
        sockets \
        pcntl \
        posix

# Install Redis extension
RUN pecl install redis \
    && docker-php-ext-enable redis

# Install Composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Set working directory
WORKDIR /var/www/html

# Copy application files
COPY . .

# Install dependencies
RUN composer install --no-dev --optimize-autoloader \
    && npm ci --production \
    && npm run production

# Set permissions
RUN chown -R www-data:www-data /var/www/html \
    && chmod -R 755 /var/www/html/storage \
    && chmod -R 755 /var/www/html/bootstrap/cache

# Copy configuration files
COPY docker/nginx.conf /etc/nginx/nginx.conf
COPY docker/php.ini /usr/local/etc/php/conf.d/99-custom.ini
COPY docker/supervisord.conf /etc/supervisor/conf.d/supervisord.conf

# Health check
HEALTHCHECK --interval=30s --timeout=3s --start-period=5s --retries=3 \
    CMD curl -f http://localhost:8080/health/2fa || exit 1

EXPOSE 8080

CMD ["/usr/bin/supervisord", "-c", "/etc/supervisor/conf.d/supervisord.conf"]
```

### Docker Compose Production

```yaml
# docker-compose.prod.yml
version: '3.8'

services:
  app:
    build:
      context: .
      dockerfile: Dockerfile
    image: laravel-2fa:${VERSION}
    environment:
      - APP_ENV=production
      - APP_DEBUG=false
      - LOG_CHANNEL=stderr
      - DB_HOST=database
      - REDIS_HOST=redis
      - QUEUE_CONNECTION=redis
    volumes:
      - storage_data:/var/www/html/storage
      - ./docker/php.ini:/usr/local/etc/php/conf.d/99-custom.ini
    networks:
      - app-network
    depends_on:
      - database
      - redis
    deploy:
      replicas: 3
      resources:
        limits:
          cpus: '2'
          memory: 4G
        reservations:
          cpus: '1'
          memory: 2G
    restart: unless-stopped
    healthcheck:
      test: ["CMD", "curl", "-f", "http://localhost:8080/health/2fa"]
      interval: 30s
      timeout: 10s
      retries: 3

  database:
    image: mysql:8.0
    environment:
      MYSQL_ROOT_PASSWORD: ${DB_ROOT_PASSWORD}
      MYSQL_DATABASE: ${DB_DATABASE}
      MYSQL_USER: ${DB_USERNAME}
      MYSQL_PASSWORD: ${DB_PASSWORD}
    volumes:
      - db_data:/var/lib/mysql
      - ./docker/mysql.cnf:/etc/mysql/conf.d/custom.cnf
    networks:
      - app-network
    deploy:
      resources:
        limits:
          cpus: '4'
          memory: 8G
    restart: unless-stopped
    healthcheck:
      test: ["CMD", "mysqladmin", "ping", "-h", "localhost"]
      interval: 30s
      timeout: 10s
      retries: 3

  redis:
    image: redis:7-alpine
    command: redis-server --appendonly yes --maxmemory 1gb --maxmemory-policy allkeys-lru
    volumes:
      - redis_data:/data
      - ./docker/redis.conf:/etc/redis/redis.conf
    networks:
      - app-network
    deploy:
      resources:
        limits:
          cpus: '2'
          memory: 2G
    restart: unless-stopped
    healthcheck:
      test: ["CMD", "redis-cli", "ping"]
      interval: 30s
      timeout: 10s
      retries: 3

  nginx:
    image: nginx:alpine
    ports:
      - "80:80"
      - "443:443"
    volumes:
      - ./docker/nginx.conf:/etc/nginx/nginx.conf
      - ./ssl:/etc/ssl/certs
    networks:
      - app-network
    depends_on:
      - app
    restart: unless-stopped
    healthcheck:
      test: ["CMD", "curl", "-f", "http://localhost/health"]
      interval: 30s
      timeout: 10s
      retries: 3

  queue-worker:
    image: laravel-2fa:${VERSION}
    command: php artisan queue:work --tries=3 --max-time=3600
    environment:
      - APP_ENV=production
      - DB_HOST=database
      - REDIS_HOST=redis
    volumes:
      - storage_data:/var/www/html/storage
    networks:
      - app-network
    depends_on:
      - database
      - redis
    deploy:
      replicas: 2
    restart: unless-stopped

  scheduler:
    image: laravel-2fa:${VERSION}
    command: /bin/sh -c "while true; do php artisan schedule:run; sleep 60; done"
    environment:
      - APP_ENV=production
      - DB_HOST=database
      - REDIS_HOST=redis
    volumes:
      - storage_data:/var/www/html/storage
    networks:
      - app-network
    depends_on:
      - database
      - redis
    restart: unless-stopped

volumes:
  db_data:
    driver: local
  redis_data:
    driver: local
  storage_data:
    driver: local

networks:
  app-network:
    driver: bridge
```

## Load Balancing

### HAProxy Configuration

```bash
# /etc/haproxy/haproxy.cfg
global
    daemon
    log stdout local0 info
    chroot /var/lib/haproxy
    stats socket /run/haproxy/admin.sock mode 660 level admin
    stats timeout 30s
    user haproxy
    group haproxy

    # SSL
    ssl-default-bind-ciphers ECDHE-RSA-AES256-GCM-SHA384:ECDHE-RSA-CHACHA20-POLY1305
    ssl-default-bind-options ssl-min-ver TLSv1.2 no-tls-tickets

defaults
    mode http
    log global
    option httplog
    option dontlognull
    option log-health-checks
    option forwardfor
    option http-server-close
    timeout connect 5s
    timeout client 50s
    timeout server 50s
    errorfile 400 /etc/haproxy/errors/400.http
    errorfile 403 /etc/haproxy/errors/403.http
    errorfile 408 /etc/haproxy/errors/408.http
    errorfile 500 /etc/haproxy/errors/500.http
    errorfile 502 /etc/haproxy/errors/502.http
    errorfile 503 /etc/haproxy/errors/503.http
    errorfile 504 /etc/haproxy/errors/504.http

frontend http_frontend
    bind *:80
    bind *:443 ssl crt /etc/ssl/certs/laravel-2fa.pem

    # Redirect HTTP to HTTPS
    redirect scheme https if !{ ssl_fc }

    # Security headers
    http-response set-header Strict-Transport-Security "max-age=31536000; includeSubDomains; preload"
    http-response set-header X-Frame-Options "DENY"
    http-response set-header X-Content-Type-Options "nosniff"
    http-response set-header X-XSS-Protection "1; mode=block"

    # Rate limiting
    stick-table type ip size 100k expire 30s store http_req_rate(10s)
    http-request track-sc0 src
    http-request reject if { sc_http_req_rate(0) gt 20 }

    # Health check endpoint
    acl health_check path_beg /health
    use_backend health_backend if health_check

    # 2FA endpoints (sticky sessions)
    acl two_factor_path path_beg /two-factor/
    use_backend two_factor_backend if two_factor_path

    # Default backend
    default_backend web_backend

backend web_backend
    balance roundrobin
    option httpchk GET /health/2fa
    http-check expect status 200

    server web1 10.0.10.10:8080 check
    server web2 10.0.10.11:8080 check
    server web3 10.0.10.12:8080 check

backend two_factor_backend
    balance roundrobin
    option httpchk GET /health/2fa
    cookie SERVERID insert indirect nocache

    server web1 10.0.10.10:8080 check cookie web1
    server web2 10.0.10.11:8080 check cookie web2
    server web3 10.0.10.12:8080 check cookie web3

backend health_backend
    server health 127.0.0.1:8081 check

listen stats
    bind *:8404
    stats enable
    stats uri /stats
    stats refresh 30s
    stats admin if TRUE
```

### Nginx Load Balancer

```nginx
# /etc/nginx/nginx.conf
upstream laravel_2fa {
    least_conn;
    server 10.0.10.10:8080 max_fails=3 fail_timeout=30s;
    server 10.0.10.11:8080 max_fails=3 fail_timeout=30s;
    server 10.0.10.12:8080 max_fails=3 fail_timeout=30s;
}

# Rate limiting
limit_req_zone $binary_remote_addr zone=auth:10m rate=5r/m;
limit_req_zone $binary_remote_addr zone=api:10m rate=100r/m;

server {
    listen 80;
    server_name your-app.com;
    return 301 https://$server_name$request_uri;
}

server {
    listen 443 ssl http2;
    server_name your-app.com;

    # SSL Configuration
    ssl_certificate /etc/ssl/certs/your-app.crt;
    ssl_certificate_key /etc/ssl/private/your-app.key;
    ssl_protocols TLSv1.2 TLSv1.3;
    ssl_ciphers ECDHE-RSA-AES256-GCM-SHA384:ECDHE-RSA-CHACHA20-POLY1305;
    ssl_prefer_server_ciphers off;
    ssl_session_cache shared:SSL:10m;
    ssl_session_timeout 1d;

    # Security Headers
    add_header Strict-Transport-Security "max-age=31536000; includeSubDomains; preload" always;
    add_header X-Frame-Options DENY always;
    add_header X-Content-Type-Options nosniff always;
    add_header X-XSS-Protection "1; mode=block" always;
    add_header Referrer-Policy "strict-origin-when-cross-origin" always;

    # Health check
    location /health {
        access_log off;
        return 200 "healthy\n";
        add_header Content-Type text/plain;
    }

    # 2FA endpoints with sticky sessions
    location /two-factor/ {
        limit_req zone=auth burst=10 nodelay;

        proxy_pass http://laravel_2fa;
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;

        # Sticky sessions for 2FA
        ip_hash;
    }

    # API endpoints
    location /api/ {
        limit_req zone=api burst=200 nodelay;

        proxy_pass http://laravel_2fa;
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
    }

    # Default location
    location / {
        proxy_pass http://laravel_2fa;
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;

        proxy_connect_timeout 5s;
        proxy_send_timeout 60s;
        proxy_read_timeout 60s;
    }
}
```

## Database Configuration

### MySQL Production Configuration

```cnf
# /etc/mysql/mysql.conf.d/production.cnf
[mysqld]
# Basic settings
server-id = 1
bind-address = 10.0.20.10
port = 3306

# Character set
character-set-server = utf8mb4
collation-server = utf8mb4_unicode_ci

# Performance settings
max_connections = 500
thread_cache_size = 100
table_open_cache = 4000
table_definition_cache = 2000

# Memory settings
innodb_buffer_pool_size = 16G
innodb_buffer_pool_instances = 16
innodb_log_buffer_size = 64M
key_buffer_size = 256M
max_heap_table_size = 256M
tmp_table_size = 256M

# InnoDB settings
innodb_file_per_table = 1
innodb_flush_log_at_trx_commit = 1
innodb_log_file_size = 1G
innodb_log_files_in_group = 2
innodb_thread_concurrency = 0
innodb_lock_wait_timeout = 120

# Binary logging
log-bin = mysql-bin
binlog_format = ROW
binlog_row_image = FULL
expire_logs_days = 7
max_binlog_size = 100M

# Slow query log
slow_query_log = 1
slow_query_log_file = /var/log/mysql/slow.log
long_query_time = 2
log_queries_not_using_indexes = 1

# SSL settings
ssl-ca = /etc/ssl/mysql/ca-cert.pem
ssl-cert = /etc/ssl/mysql/server-cert.pem
ssl-key = /etc/ssl/mysql/server-key.pem
require_secure_transport = ON
```

### PostgreSQL Production Configuration

```conf
# postgresql.conf
listen_addresses = '10.0.20.10'
port = 5432
max_connections = 200

# Memory settings
shared_buffers = 8GB
effective_cache_size = 24GB
work_mem = 64MB
maintenance_work_mem = 1GB

# WAL settings
wal_level = replica
archive_mode = on
archive_command = 'cp %p /var/lib/postgresql/archive/%f'
max_wal_senders = 3
wal_keep_segments = 100

# Checkpoint settings
checkpoint_completion_target = 0.9
checkpoint_timeout = 15min
max_wal_size = 4GB
min_wal_size = 1GB

# Logging
log_destination = 'stderr'
logging_collector = on
log_directory = '/var/log/postgresql'
log_filename = 'postgresql-%Y-%m-%d_%H%M%S.log'
log_min_duration_statement = 1000
log_checkpoints = on
log_connections = on
log_disconnections = on
log_lock_waits = on

# SSL settings
ssl = on
ssl_cert_file = '/etc/ssl/postgresql/server.crt'
ssl_key_file = '/etc/ssl/postgresql/server.key'
ssl_ca_file = '/etc/ssl/postgresql/ca.crt'
```

### Database Replication Setup

```bash
#!/bin/bash
# setup-mysql-replication.sh

# Master configuration
mysql -u root -p << EOF
CREATE USER 'repl'@'%' IDENTIFIED BY 'SecureReplicationPassword123!';
GRANT REPLICATION SLAVE ON *.* TO 'repl'@'%';
FLUSH PRIVILEGES;

RESET MASTER;
FLUSH TABLES WITH READ LOCK;
SHOW MASTER STATUS;
EOF

# Slave configuration
mysql -u root -p << EOF
CHANGE MASTER TO
  MASTER_HOST='10.0.20.10',
  MASTER_USER='repl',
  MASTER_PASSWORD='SecureReplicationPassword123!',
  MASTER_LOG_FILE='mysql-bin.000001',
  MASTER_LOG_POS=154;

START SLAVE;
SHOW SLAVE STATUS\G
EOF
```

## Security Hardening

### System Security

```bash
#!/bin/bash
# system-hardening.sh

# Update system
apt update && apt upgrade -y

# Install security tools
apt install -y fail2ban ufw aide rkhunter chkrootkit

# Configure firewall
ufw default deny incoming
ufw default allow outgoing
ufw allow ssh
ufw allow http
ufw allow https
ufw enable

# Configure fail2ban
cat > /etc/fail2ban/jail.local << EOF
[DEFAULT]
bantime = 3600
findtime = 600
maxretry = 5

[sshd]
enabled = true
port = ssh
filter = sshd
logpath = /var/log/auth.log
maxretry = 3

[nginx-http-auth]
enabled = true
filter = nginx-http-auth
port = http,https
logpath = /var/log/nginx/error.log
maxretry = 3

[nginx-req-limit]
enabled = true
filter = nginx-req-limit
port = http,https
logpath = /var/log/nginx/error.log
maxretry = 10
EOF

systemctl enable fail2ban
systemctl start fail2ban

# Disable unnecessary services
systemctl disable bluetooth
systemctl disable cups
systemctl disable avahi-daemon

# Secure SSH
sed -i 's/#PermitRootLogin yes/PermitRootLogin no/' /etc/ssh/sshd_config
sed -i 's/#PasswordAuthentication yes/PasswordAuthentication no/' /etc/ssh/sshd_config
sed -i 's/#PubkeyAuthentication yes/PubkeyAuthentication yes/' /etc/ssh/sshd_config
systemctl restart ssh

# Set up AIDE (file integrity monitoring)
aideinit
mv /var/lib/aide/aide.db.new /var/lib/aide/aide.db

# Configure automatic security updates
apt install -y unattended-upgrades
echo 'Unattended-Upgrade::Automatic-Reboot "false";' >> /etc/apt/apt.conf.d/50unattended-upgrades
```

### Application Security

```bash
#!/bin/bash
# app-security-setup.sh

# Set secure file permissions
find /var/www/html -type f -exec chmod 644 {} \;
find /var/www/html -type d -exec chmod 755 {} \;
chmod -R 775 /var/www/html/storage
chmod -R 775 /var/www/html/bootstrap/cache

# Set ownership
chown -R www-data:www-data /var/www/html

# Secure configuration files
chmod 600 /var/www/html/.env
chown www-data:www-data /var/www/html/.env

# Set up log rotation
cat > /etc/logrotate.d/laravel-2fa << EOF
/var/www/html/storage/logs/*.log {
    daily
    missingok
    rotate 52
    compress
    delaycompress
    notifempty
    create 644 www-data www-data
    postrotate
        /bin/kill -USR1 \$(cat /var/run/php-fpm.pid 2>/dev/null) 2>/dev/null || true
    endscript
}
EOF

# Set up PHP security
cat > /etc/php/8.2/fpm/conf.d/99-security.ini << EOF
expose_php = Off
display_errors = Off
display_startup_errors = Off
log_errors = On
error_log = /var/log/php_errors.log
allow_url_fopen = Off
allow_url_include = Off
session.cookie_httponly = 1
session.cookie_secure = 1
session.use_strict_mode = 1
session.cookie_samesite = "Strict"
EOF

systemctl restart php8.2-fpm
```

## Monitoring & Alerting

### Prometheus Configuration

```yaml
# prometheus.yml
global:
  scrape_interval: 15s
  evaluation_interval: 15s

rule_files:
  - "2fa_alerts.yml"

scrape_configs:
  - job_name: 'laravel-2fa'
    static_configs:
      - targets: ['10.0.10.10:8080', '10.0.10.11:8080', '10.0.10.12:8080']
    metrics_path: '/metrics'
    scrape_interval: 30s

  - job_name: 'mysql'
    static_configs:
      - targets: ['10.0.20.10:9104']

  - job_name: 'redis'
    static_configs:
      - targets: ['10.0.30.10:9121']

  - job_name: 'nginx'
    static_configs:
      - targets: ['10.0.10.10:9113', '10.0.10.11:9113', '10.0.10.12:9113']

alerting:
  alertmanagers:
    - static_configs:
        - targets:
          - alertmanager:9093
```

### Alert Rules

```yaml
# 2fa_alerts.yml
groups:
  - name: laravel-2fa
    rules:
      - alert: HighFailureRate
        expr: rate(two_factor_failed_attempts_total[5m]) > 0.1
        for: 2m
        labels:
          severity: warning
        annotations:
          summary: "High 2FA failure rate detected"
          description: "2FA failure rate is {{ $value }} per second"

      - alert: DatabaseDown
        expr: mysql_up == 0
        for: 1m
        labels:
          severity: critical
        annotations:
          summary: "Database is down"
          description: "MySQL database is not responding"

      - alert: HighResponseTime
        expr: histogram_quantile(0.95, rate(http_request_duration_seconds_bucket[5m])) > 2
        for: 5m
        labels:
          severity: warning
        annotations:
          summary: "High response time"
          description: "95th percentile response time is {{ $value }} seconds"

      - alert: SecurityIncident
        expr: increase(security_incidents_total[1m]) > 0
        for: 0m
        labels:
          severity: critical
        annotations:
          summary: "Security incident detected"
          description: "{{ $value }} security incidents in the last minute"
```

### Grafana Dashboard

```json
{
  "dashboard": {
    "title": "Laravel 2FA Monitoring",
    "panels": [
      {
        "title": "Authentication Success Rate",
        "type": "stat",
        "targets": [
          {
            "expr": "rate(two_factor_success_total[5m]) / (rate(two_factor_success_total[5m]) + rate(two_factor_failed_total[5m])) * 100",
            "legendFormat": "Success Rate %"
          }
        ]
      },
      {
        "title": "Active Sessions",
        "type": "graph",
        "targets": [
          {
            "expr": "active_sessions_total",
            "legendFormat": "Active Sessions"
          }
        ]
      },
      {
        "title": "Response Time",
        "type": "graph",
        "targets": [
          {
            "expr": "histogram_quantile(0.50, rate(http_request_duration_seconds_bucket[5m]))",
            "legendFormat": "50th percentile"
          },
          {
            "expr": "histogram_quantile(0.95, rate(http_request_duration_seconds_bucket[5m]))",
            "legendFormat": "95th percentile"
          }
        ]
      },
      {
        "title": "Database Connections",
        "type": "graph",
        "targets": [
          {
            "expr": "mysql_global_status_threads_connected",
            "legendFormat": "Connected"
          },
          {
            "expr": "mysql_global_variables_max_connections",
            "legendFormat": "Max Connections"
          }
        ]
      }
    ]
  }
}
```

## Backup & Recovery

### Database Backup Strategy

```bash
#!/bin/bash
# backup-database.sh

set -e

BACKUP_DIR="/backups/mysql"
DATE=$(date +%Y%m%d_%H%M%S)
DB_NAME="laravel_2fa"

# Create backup directory
mkdir -p $BACKUP_DIR

# Full backup
mysqldump --single-transaction --routines --triggers \
  --all-databases > $BACKUP_DIR/full_backup_$DATE.sql

# Compress backup
gzip $BACKUP_DIR/full_backup_$DATE.sql

# Upload to S3
aws s3 cp $BACKUP_DIR/full_backup_$DATE.sql.gz \
  s3://your-backups/mysql/full_backup_$DATE.sql.gz

# Keep local backups for 7 days
find $BACKUP_DIR -name "full_backup_*.sql.gz" -mtime +7 -delete

# Binary log backup
mysqlbinlog --read-from-remote-server --host=10.0.20.10 \
  --raw --stop-never mysql-bin > $BACKUP_DIR/binlog_$DATE.log &

echo "Backup completed: full_backup_$DATE.sql.gz"
```

### Application Backup

```bash
#!/bin/bash
# backup-application.sh

set -e

BACKUP_DIR="/backups/app"
DATE=$(date +%Y%m%d_%H%M%S)
APP_DIR="/var/www/html"

mkdir -p $BACKUP_DIR

# Backup application files
tar -czf $BACKUP_DIR/app_backup_$DATE.tar.gz \
  --exclude='vendor' \
  --exclude='node_modules' \
  --exclude='storage/logs' \
  --exclude='storage/cache' \
  $APP_DIR

# Backup storage
tar -czf $BACKUP_DIR/storage_backup_$DATE.tar.gz \
  $APP_DIR/storage/app \
  $APP_DIR/storage/framework/sessions

# Upload to S3
aws s3 cp $BACKUP_DIR/app_backup_$DATE.tar.gz \
  s3://your-backups/app/app_backup_$DATE.tar.gz

aws s3 cp $BACKUP_DIR/storage_backup_$DATE.tar.gz \
  s3://your-backups/app/storage_backup_$DATE.tar.gz

# Cleanup local backups
find $BACKUP_DIR -name "*.tar.gz" -mtime +7 -delete
```

### Disaster Recovery Plan

```yaml
# disaster-recovery.yml
recovery_scenarios:
  single_server_failure:
    rto: 15 minutes  # Recovery Time Objective
    rpo: 5 minutes   # Recovery Point Objective
    steps:
      - Remove failed server from load balancer
      - Start replacement server
      - Deploy application
      - Add to load balancer
      - Verify health checks

  database_failure:
    rto: 30 minutes
    rpo: 1 minute
    steps:
      - Promote read replica to master
      - Update application configuration
      - Restart application servers
      - Setup new read replica
      - Verify data consistency

  complete_datacenter_failure:
    rto: 2 hours
    rpo: 15 minutes
    steps:
      - Activate secondary datacenter
      - Restore from latest backup
      - Update DNS records
      - Notify users of temporary service impact
      - Perform full system verification

automated_recovery:
  health_checks:
    - endpoint: /health/2fa
      interval: 30s
      timeout: 5s
      retries: 3

  failover_triggers:
    - consecutive_failures: 3
    - response_time_threshold: 10s
    - error_rate_threshold: 50%
```

## Performance Optimization

### PHP Optimization

```ini
# /etc/php/8.2/fpm/pool.d/laravel-2fa.conf
[laravel-2fa]
user = www-data
group = www-data
listen = /run/php/php8.2-fpm-laravel-2fa.sock
listen.owner = www-data
listen.group = www-data
listen.mode = 0660

pm = dynamic
pm.max_children = 50
pm.start_servers = 10
pm.min_spare_servers = 5
pm.max_spare_servers = 20
pm.max_requests = 1000

php_admin_value[memory_limit] = 256M
php_admin_value[max_execution_time] = 300
php_admin_value[upload_max_filesize] = 10M
php_admin_value[post_max_size] = 10M

php_admin_flag[opcache.enable] = on
php_admin_value[opcache.memory_consumption] = 128
php_admin_value[opcache.interned_strings_buffer] = 16
php_admin_value[opcache.max_accelerated_files] = 10000
php_admin_value[opcache.validate_timestamps] = 0
php_admin_value[opcache.save_comments] = 0
php_admin_value[opcache.fast_shutdown] = 1
```

### Redis Configuration

```conf
# /etc/redis/redis.conf
bind 10.0.30.10
port 6379
protected-mode yes
requirepass SecureRedisPassword123!

tcp-backlog 511
tcp-keepalive 300

timeout 0
tcp-keepalive 300

loglevel notice
logfile /var/log/redis/redis-server.log

databases 16

# Persistence
save 900 1
save 300 10
save 60 10000

rdbcompression yes
rdbchecksum yes
dbfilename dump.rdb
dir /var/lib/redis

# Memory management
maxmemory 4gb
maxmemory-policy allkeys-lru
maxmemory-samples 5

# Security
rename-command FLUSHDB ""
rename-command FLUSHALL ""
rename-command DEBUG ""
rename-command CONFIG ""
```

### Caching Strategy

```php
// config/cache.php
'stores' => [
    'redis' => [
        'driver' => 'redis',
        'connection' => 'cache',
        'lock_connection' => 'default',
    ],

    'redis_sessions' => [
        'driver' => 'redis',
        'connection' => 'sessions',
    ],

    'redis_analytics' => [
        'driver' => 'redis',
        'connection' => 'analytics',
    ],
],

'connections' => [
    'cache' => [
        'host' => env('REDIS_CACHE_HOST', '127.0.0.1'),
        'password' => env('REDIS_CACHE_PASSWORD'),
        'port' => env('REDIS_CACHE_PORT', 6379),
        'database' => 0,
        'options' => [
            'prefix' => env('REDIS_CACHE_PREFIX', 'laravel_2fa_cache:'),
        ],
    ],

    'sessions' => [
        'host' => env('REDIS_SESSION_HOST', '127.0.0.1'),
        'password' => env('REDIS_SESSION_PASSWORD'),
        'port' => env('REDIS_SESSION_PORT', 6379),
        'database' => 1,
    ],

    'analytics' => [
        'host' => env('REDIS_ANALYTICS_HOST', '127.0.0.1'),
        'password' => env('REDIS_ANALYTICS_PASSWORD'),
        'port' => env('REDIS_ANALYTICS_PORT', 6379),
        'database' => 2,
    ],
],
```

## Deployment Automation

### CI/CD Pipeline

```yaml
# .github/workflows/deploy.yml
name: Deploy to Production

on:
  push:
    branches: [main]
    tags: ['v*']

jobs:
  test:
    runs-on: ubuntu-latest
    steps:
      - uses: actions/checkout@v3
      - name: Setup PHP
        uses: shivammathur/setup-php@v2
        with:
          php-version: 8.2
      - name: Install dependencies
        run: composer install --no-dev --optimize-autoloader
      - name: Run tests
        run: php artisan test
      - name: Security scan
        run: composer audit

  build:
    needs: test
    runs-on: ubuntu-latest
    steps:
      - uses: actions/checkout@v3
      - name: Build Docker image
        run: |
          docker build -t laravel-2fa:${GITHUB_SHA} .
          docker tag laravel-2fa:${GITHUB_SHA} laravel-2fa:latest
      - name: Push to registry
        run: |
          echo ${{ secrets.DOCKER_PASSWORD }} | docker login -u ${{ secrets.DOCKER_USERNAME }} --password-stdin
          docker push laravel-2fa:${GITHUB_SHA}
          docker push laravel-2fa:latest

  deploy:
    needs: build
    runs-on: ubuntu-latest
    if: github.ref == 'refs/heads/main'
    steps:
      - name: Deploy to production
        run: |
          ssh ${{ secrets.DEPLOY_USER }}@${{ secrets.DEPLOY_HOST }} '
            cd /opt/laravel-2fa
            docker-compose pull
            docker-compose up -d --remove-orphans
            docker system prune -f
          '
      - name: Health check
        run: |
          sleep 30
          curl -f https://your-app.com/health/2fa
```

---

**Production Deployment Complete!** 🚀

Your Laravel 2FA v1.2 Enterprise is now ready for production deployment with enterprise-grade infrastructure, security, and monitoring.

For ongoing operations:
- [Monitoring Guide](./monitoring.md)
- [Performance Optimization](./performance.md)
- [Security Best Practices](../best-practices/security.md)
- [Incident Response](./incident-response.md)