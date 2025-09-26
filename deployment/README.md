# Laravel 2FA Enterprise v1.2 Deployment Guide

This comprehensive deployment guide covers enterprise-grade deployment, migration, and operations for Laravel 2FA v1.2.

## Table of Contents

1. [System Requirements](#system-requirements)
2. [Pre-deployment Setup](#pre-deployment-setup)
3. [Deployment Strategies](#deployment-strategies)
4. [Zero-Downtime Migration](#zero-downtime-migration)
5. [Multi-Tenant Deployment](#multi-tenant-deployment)
6. [Monitoring & Health Checks](#monitoring--health-checks)
7. [Disaster Recovery](#disaster-recovery)
8. [Operations & Maintenance](#operations--maintenance)
9. [Troubleshooting](#troubleshooting)

## System Requirements

### Infrastructure Requirements

#### Production Environment
- **Kubernetes**: v1.24+ with RBAC enabled
- **Nodes**: Minimum 3 nodes, 4 CPU cores, 16GB RAM each
- **Storage**: Persistent volumes with ReadWriteMany support
- **Network**: Load balancer with SSL termination
- **Database**: MySQL 8.0+ or PostgreSQL 13+
- **Cache**: Redis 6.0+ (clustered for high availability)

#### Resource Allocations
- **Application Pods**: 512Mi-1Gi RAM, 250m-500m CPU
- **Worker Pods**: 256Mi-1Gi RAM, 100m-500m CPU
- **Database**: 2Gi+ RAM, 1+ CPU cores
- **Redis**: 1Gi+ RAM, 250m+ CPU

### Software Requirements

#### CI/CD Pipeline
- **GitHub Actions** or **GitLab CI/CD**
- **Docker**: v20.10+
- **kubectl**: v1.24+
- **Helm**: v3.8+ (optional)

#### Monitoring & Observability
- **Prometheus**: v2.40+
- **Grafana**: v9.0+
- **AlertManager**: v0.25+
- **Jaeger**: v1.38+ (for tracing)

## Pre-deployment Setup

### 1. Environment Preparation

#### Kubernetes Cluster Setup
```bash
# Verify cluster is ready
kubectl cluster-info
kubectl get nodes

# Create namespace
kubectl create namespace laravel-2fa
kubectl create namespace laravel-2fa-staging
```

#### Secrets Configuration
```bash
# Create application secrets
kubectl create secret generic laravel-2fa-secrets \
  --from-literal=APP_KEY="base64:YOUR_APP_KEY_HERE" \
  --from-literal=DB_PASSWORD="secure_database_password" \
  --from-literal=REDIS_PASSWORD="secure_redis_password" \
  --from-literal=JWT_SECRET="your_jwt_secret" \
  -n laravel-2fa

# Create registry pull secrets (if using private registry)
kubectl create secret docker-registry ghcr-secret \
  --docker-server=ghcr.io \
  --docker-username=your-username \
  --docker-password=your-token \
  -n laravel-2fa
```

#### SSL Certificate Setup
```bash
# Install cert-manager (if not already installed)
kubectl apply -f https://github.com/cert-manager/cert-manager/releases/download/v1.13.0/cert-manager.yaml

# Create cluster issuer for Let's Encrypt
kubectl apply -f deployment/kubernetes/cert-manager/cluster-issuer.yaml
```

### 2. Database Setup

#### MySQL Configuration
```sql
-- Create production database
CREATE DATABASE laravel_2fa CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- Create application user
CREATE USER 'laravel_2fa_user'@'%' IDENTIFIED BY 'secure_password_here';
GRANT ALL PRIVILEGES ON laravel_2fa.* TO 'laravel_2fa_user'@'%';
FLUSH PRIVILEGES;

-- Enable binary logging for replication (recommended)
SET GLOBAL binlog_format = 'ROW';
SET GLOBAL log_bin = ON;
```

#### Redis Configuration
```bash
# Configure Redis for production
redis-cli CONFIG SET maxmemory 2gb
redis-cli CONFIG SET maxmemory-policy allkeys-lru
redis-cli CONFIG SET save "900 1 300 10 60 10000"
```

## Deployment Strategies

### 1. Blue-Green Deployment (Recommended)

Blue-green deployment provides zero-downtime deployments with instant rollback capability.

#### Initial Deployment
```bash
# Apply all Kubernetes resources
kubectl apply -f deployment/kubernetes/namespace.yaml
kubectl apply -f deployment/kubernetes/configmap.yaml
kubectl apply -f deployment/kubernetes/secrets.yaml
kubectl apply -f deployment/kubernetes/deployment.yaml
kubectl apply -f deployment/kubernetes/service.yaml
kubectl apply -f deployment/kubernetes/ingress.yaml
kubectl apply -f deployment/kubernetes/hpa.yaml

# Verify deployment
kubectl get pods -n laravel-2fa
kubectl get services -n laravel-2fa
```

#### Blue-Green Update
```bash
# Execute blue-green deployment
./deployment/scripts/blue-green-deployment.sh v1.2.0

# Monitor deployment progress
kubectl logs -f deployment/laravel-2fa-green -n laravel-2fa
```

### 2. Rolling Updates

For gradual deployments with risk mitigation:

```bash
# Update deployment with new image
kubectl set image deployment/laravel-2fa-blue \
  laravel-2fa-app=webmonks/laravel-2fa:v1.2.0 \
  -n laravel-2fa

# Monitor rollout
kubectl rollout status deployment/laravel-2fa-blue -n laravel-2fa
```

## Zero-Downtime Migration

### Migration Process Overview

1. **Pre-migration Validation**
2. **Database Snapshot Creation**
3. **Phased Migration Execution**
4. **Post-migration Validation**
5. **Multi-tenant Migration**

### Executing Migrations

#### Automated Migration
```bash
# Run zero-downtime migration system
php deployment/scripts/zero-downtime-migration.php

# With custom configuration
BACKUP_ENABLED=true \
VALIDATION_ENABLED=true \
TENANT_BATCH_SIZE=50 \
php deployment/scripts/zero-downtime-migration.php
```

#### Manual Migration Steps
```bash
# 1. Create database backup
kubectl create job database-backup-$(date +%s) \
  --image=mysql:8.0 \
  --restart=Never \
  -n laravel-2fa \
  -- mysqldump --host=mysql-service --single-transaction laravel_2fa > backup.sql

# 2. Run migrations in phases
php artisan migrate --path=database/migrations/2024_01_08_000000_add_v1_2_columns_to_two_factor_auth_table.php --force
php artisan migrate --path=database/migrations/2024_01_09_000000_create_feature_flags_table.php --force
php artisan migrate --path=database/migrations/2024_01_10_000000_add_indexes_for_performance.php --force

# 3. Validate migration success
php artisan migrate:status
```

### Migration Rollback

If migration fails:

```bash
# Restore from backup
mysql laravel_2fa < backup.sql

# Or use automated rollback
php deployment/scripts/zero-downtime-migration.php --rollback
```

## Multi-Tenant Deployment

### Tenant Provisioning

#### Automatic Provisioning
```bash
# Provision new tenant
php deployment/scripts/tenant-provisioning.php provision '{
  "name": "Acme Corporation",
  "slug": "acme-corp",
  "email": "admin@acme.com",
  "subscription_tier": "enterprise",
  "domain": "acme.2fa.yourdomain.com"
}'
```

#### Manual Provisioning
```bash
# 1. Create tenant database
mysql -e "CREATE DATABASE tenant_acme_corp"

# 2. Create Kubernetes resources
kubectl apply -f - <<EOF
apiVersion: apps/v1
kind: Deployment
metadata:
  name: tenant-acme-corp
  namespace: laravel-2fa-tenants
spec:
  replicas: 2
  selector:
    matchLabels:
      tenant: acme-corp
  template:
    spec:
      containers:
      - name: laravel-2fa
        image: webmonks/laravel-2fa:1.2.0
        env:
        - name: TENANT_ID
          value: "acme-corp"
        - name: DB_DATABASE
          value: "tenant_acme_corp"
EOF

# 3. Run tenant migrations
kubectl exec -it deployment/tenant-acme-corp -n laravel-2fa-tenants -- \
  php artisan migrate --force
```

### Tenant Management

#### Scaling Tenants
```bash
# Scale specific tenant
php deployment/scripts/tenant-provisioning.php scale tenant-id '{
  "replicas": 5,
  "resources": {
    "cpu": "1000m",
    "memory": "2Gi"
  }
}'
```

#### Tenant Deprovisioning
```bash
# Deprovision tenant (with backup)
php deployment/scripts/tenant-provisioning.php deprovision tenant-id
```

## Monitoring & Health Checks

### Health Check Endpoints

#### Application Health
```bash
# Basic health check
curl https://2fa.yourdomain.com/health

# Detailed health check with JSON response
curl https://2fa.yourdomain.com/api/health | jq .

# Readiness check
curl https://2fa.yourdomain.com/ready
```

#### Automated Health Monitoring
```bash
# Run comprehensive health checks
./deployment/scripts/health-check.sh --url https://2fa.yourdomain.com

# Export health report to JSON
./deployment/scripts/health-check.sh --json health-report.json

# Verbose monitoring
./deployment/scripts/health-check.sh --verbose
```

### Prometheus Monitoring

#### Setup Monitoring Stack
```bash
# Install Prometheus
helm repo add prometheus-community https://prometheus-community.github.io/helm-charts
helm install prometheus prometheus-community/kube-prometheus-stack \
  --namespace monitoring \
  --create-namespace \
  --values deployment/monitoring/prometheus-values.yaml

# Apply custom monitoring configuration
kubectl apply -f deployment/monitoring/prometheus-config.yaml
kubectl apply -f deployment/monitoring/laravel-2fa-alerts.yaml
```

#### Import Grafana Dashboard
```bash
# Import pre-built dashboard
kubectl create configmap grafana-dashboard-laravel2fa \
  --from-file=deployment/monitoring/grafana-dashboard.json \
  -n monitoring

# Or manually import via Grafana UI using dashboard ID: 12345
```

### Log Management

#### Centralized Logging
```bash
# Install ELK stack (example with Helm)
helm repo add elastic https://helm.elastic.co
helm install elasticsearch elastic/elasticsearch -n logging --create-namespace
helm install kibana elastic/kibana -n logging
helm install filebeat elastic/filebeat -n logging
```

#### Log Rotation
```bash
# Configure log rotation for application logs
kubectl apply -f - <<EOF
apiVersion: v1
kind: ConfigMap
metadata:
  name: logrotate-config
data:
  logrotate.conf: |
    /var/log/laravel-2fa/*.log {
      daily
      missingok
      rotate 30
      compress
      delaycompress
      notifempty
      create 644 laravel2fa laravel2fa
    }
EOF
```

## Disaster Recovery

### Backup Strategy

#### Database Backups
```bash
# Daily automated backup
kubectl create cronjob database-backup \
  --image=mysql:8.0 \
  --schedule="0 2 * * *" \
  --restart=OnFailure \
  -n laravel-2fa \
  -- /bin/sh -c "mysqldump --single-transaction laravel_2fa | gzip > /backups/laravel-2fa-\$(date +%Y%m%d).sql.gz"
```

#### Application State Backup
```bash
# Backup persistent volumes
kubectl create -f - <<EOF
apiVersion: v1
kind: Pod
metadata:
  name: backup-pod
spec:
  containers:
  - name: backup
    image: alpine:latest
    command: ['tar', 'czf', '/backup/storage-backup.tar.gz', '/app/storage']
    volumeMounts:
    - mountPath: /app/storage
      name: app-storage
    - mountPath: /backup
      name: backup-storage
  volumes:
  - name: app-storage
    persistentVolumeClaim:
      claimName: laravel-2fa-storage
  - name: backup-storage
    persistentVolumeClaim:
      claimName: backup-storage
EOF
```

### Emergency Rollback

#### Automatic Rollback
```bash
# Execute emergency rollback
./deployment/scripts/emergency-rollback.sh

# Rollback with specific backup
./deployment/scripts/emergency-rollback.sh restore backup-20231215-120000
```

#### Manual Rollback Process
```bash
# 1. Switch traffic to previous deployment
kubectl patch service laravel-2fa-service -n laravel-2fa \
  -p '{"spec":{"selector":{"deployment-color":"blue"}}}'

# 2. Scale up previous deployment if needed
kubectl scale deployment laravel-2fa-blue --replicas=3 -n laravel-2fa

# 3. Restore database if necessary
mysql laravel_2fa < /backups/laravel-2fa-20231215.sql
```

### Disaster Recovery Testing

#### Monthly DR Test
```bash
#!/bin/bash
# Monthly disaster recovery test

# 1. Create test environment
kubectl create namespace laravel-2fa-dr-test

# 2. Restore from backup
./deployment/scripts/emergency-rollback.sh restore latest --namespace laravel-2fa-dr-test

# 3. Run validation tests
./deployment/scripts/health-check.sh --namespace laravel-2fa-dr-test

# 4. Document results
echo "DR Test completed: $(date)" >> dr-test-results.log

# 5. Cleanup
kubectl delete namespace laravel-2fa-dr-test
```

## Operations & Maintenance

### Regular Maintenance Tasks

#### Daily Operations
```bash
# Check system health
./deployment/scripts/health-check.sh

# Review resource usage
kubectl top nodes
kubectl top pods -n laravel-2fa

# Check for failed jobs
kubectl get jobs -n laravel-2fa --field-selector status.successful!=1

# Review application logs
kubectl logs -l app.kubernetes.io/name=laravel-2fa -n laravel-2fa --tail=100
```

#### Weekly Maintenance
```bash
# Update performance metrics
kubectl exec deployment/laravel-2fa-blue -n laravel-2fa -- \
  php artisan analytics:generate-reports

# Clean up old logs
kubectl exec deployment/laravel-2fa-blue -n laravel-2fa -- \
  php artisan log:clear --days=7

# Optimize database
kubectl exec deployment/mysql -n laravel-2fa -- \
  mysql -e "OPTIMIZE TABLE two_factor_auth, webauthn_credentials;"

# Review security alerts
kubectl logs -l app=prometheus -n monitoring | grep -i security
```

#### Monthly Maintenance
```bash
# Update dependencies (in staging first)
composer update --dry-run
npm audit fix --dry-run

# Review backup integrity
./deployment/scripts/backup-verification.sh

# Performance optimization review
kubectl exec deployment/laravel-2fa-blue -n laravel-2fa -- \
  php artisan optimize:performance

# Security audit
./deployment/scripts/security-audit.sh
```

### Scaling Operations

#### Horizontal Scaling
```bash
# Scale application pods
kubectl scale deployment laravel-2fa-blue --replicas=10 -n laravel-2fa

# Scale worker pods
kubectl scale deployment laravel-2fa-worker --replicas=5 -n laravel-2fa

# Update HPA for automatic scaling
kubectl patch hpa laravel-2fa-blue-hpa -n laravel-2fa \
  -p '{"spec":{"maxReplicas":20}}'
```

#### Vertical Scaling
```bash
# Update resource requests/limits
kubectl patch deployment laravel-2fa-blue -n laravel-2fa \
  -p '{"spec":{"template":{"spec":{"containers":[{"name":"laravel-2fa-app","resources":{"requests":{"cpu":"1000m","memory":"2Gi"},"limits":{"cpu":"2000m","memory":"4Gi"}}}]}}}}'
```

### Performance Optimization

#### Database Optimization
```sql
-- Analyze and optimize tables
ANALYZE TABLE two_factor_auth, webauthn_credentials, tenants;

-- Update statistics
UPDATE mysql.innodb_table_stats SET last_update=NOW();

-- Review slow queries
SELECT * FROM mysql.slow_log WHERE start_time > DATE_SUB(NOW(), INTERVAL 1 DAY);
```

#### Application Optimization
```bash
# Clear and rebuild caches
kubectl exec deployment/laravel-2fa-blue -n laravel-2fa -- php artisan config:cache
kubectl exec deployment/laravel-2fa-blue -n laravel-2fa -- php artisan route:cache
kubectl exec deployment/laravel-2fa-blue -n laravel-2fa -- php artisan view:cache

# Optimize autoloader
kubectl exec deployment/laravel-2fa-blue -n laravel-2fa -- composer dump-autoload --optimize --classmap-authoritative
```

## Troubleshooting

### Common Issues

#### Deployment Issues

**Issue**: Pods stuck in `Pending` state
```bash
# Check resource availability
kubectl describe pod <pod-name> -n laravel-2fa
kubectl get nodes -o wide
kubectl top nodes

# Solution: Scale cluster or adjust resource requests
```

**Issue**: Application not accessible
```bash
# Check service and ingress
kubectl get svc -n laravel-2fa
kubectl get ingress -n laravel-2fa
kubectl describe ingress laravel-2fa-ingress -n laravel-2fa

# Check DNS resolution
nslookup 2fa.yourdomain.com
```

**Issue**: Database connection failures
```bash
# Check database pod status
kubectl get pods -l app=mysql -n laravel-2fa
kubectl logs -l app=mysql -n laravel-2fa

# Test connectivity
kubectl exec deployment/laravel-2fa-blue -n laravel-2fa -- \
  php artisan db:show
```

#### Performance Issues

**Issue**: Slow response times
```bash
# Check resource usage
kubectl top pods -n laravel-2fa
kubectl describe hpa -n laravel-2fa

# Check database performance
kubectl exec deployment/mysql -n laravel-2fa -- \
  mysql -e "SHOW PROCESSLIST;"

# Review slow query log
kubectl exec deployment/mysql -n laravel-2fa -- \
  mysql -e "SELECT * FROM mysql.slow_log ORDER BY start_time DESC LIMIT 10;"
```

**Issue**: High memory usage
```bash
# Check memory leaks
kubectl exec deployment/laravel-2fa-blue -n laravel-2fa -- \
  php artisan queue:restart

# Optimize memory usage
kubectl exec deployment/laravel-2fa-blue -n laravel-2fa -- \
  php artisan config:cache
```

#### Security Issues

**Issue**: Failed 2FA attempts spike
```bash
# Check security logs
kubectl logs -l app.kubernetes.io/name=laravel-2fa -n laravel-2fa | grep "2FA_FAILED"

# Review blocked IPs
kubectl exec deployment/laravel-2fa-blue -n laravel-2fa -- \
  php artisan security:blocked-ips

# Implement additional rate limiting
kubectl apply -f deployment/security/enhanced-rate-limiting.yaml
```

### Debug Commands

#### Application Debugging
```bash
# Enable debug mode temporarily
kubectl patch deployment laravel-2fa-blue -n laravel-2fa \
  -p '{"spec":{"template":{"spec":{"containers":[{"name":"laravel-2fa-app","env":[{"name":"APP_DEBUG","value":"true"}]}]}}}}'

# Check application logs
kubectl logs -f deployment/laravel-2fa-blue -n laravel-2fa

# Execute artisan commands
kubectl exec -it deployment/laravel-2fa-blue -n laravel-2fa -- php artisan tinker
```

#### Database Debugging
```bash
# Check database status
kubectl exec deployment/mysql -n laravel-2fa -- \
  mysql -e "SHOW STATUS LIKE 'Threads_%';"

# Monitor database connections
kubectl exec deployment/mysql -n laravel-2fa -- \
  mysql -e "SHOW PROCESSLIST;" | wc -l

# Check table sizes
kubectl exec deployment/mysql -n laravel-2fa -- \
  mysql -e "SELECT table_name, round(((data_length + index_length) / 1024 / 1024), 2) 'DB Size in MB' FROM information_schema.tables WHERE table_schema = 'laravel_2fa';"
```

### Recovery Procedures

#### Complete System Recovery
```bash
# 1. Stop current deployment
kubectl scale deployment laravel-2fa-blue --replicas=0 -n laravel-2fa
kubectl scale deployment laravel-2fa-green --replicas=0 -n laravel-2fa

# 2. Restore database from backup
./deployment/scripts/emergency-rollback.sh restore latest

# 3. Deploy known-good version
./deployment/scripts/blue-green-deployment.sh v1.1.5

# 4. Validate system health
./deployment/scripts/health-check.sh

# 5. Scale up gradually
kubectl scale deployment laravel-2fa-blue --replicas=1 -n laravel-2fa
# Monitor and increase replicas as needed
```

## Security Considerations

### Network Security
- Use NetworkPolicies for pod-to-pod communication control
- Implement TLS everywhere (pod-to-pod, external communication)
- Regular security scanning of container images
- WAF integration for web application protection

### Secret Management
- Use Kubernetes secrets with encryption at rest
- Rotate secrets regularly (quarterly minimum)
- Use service accounts with minimal required permissions
- Implement secret scanning in CI/CD pipeline

### Compliance
- Enable audit logging for all operations
- Implement data retention policies
- Regular penetration testing
- SOC2/PCI-DSS compliance validation

## Support and Resources

### Emergency Contacts
- **DevOps Team**: devops@yourdomain.com
- **Security Team**: security@yourdomain.com
- **On-call Engineer**: +1-555-ONCALL

### Documentation Links
- [Laravel 2FA Documentation](https://docs.laravel2fa.com)
- [Kubernetes Documentation](https://kubernetes.io/docs/)
- [Prometheus Monitoring Guide](https://prometheus.io/docs/)

### Monitoring Dashboards
- **Production Dashboard**: https://grafana.yourdomain.com/dashboard/laravel-2fa-prod
- **Staging Dashboard**: https://grafana.yourdomain.com/dashboard/laravel-2fa-staging
- **Alerting**: https://alertmanager.yourdomain.com

---

**Document Version**: 1.2.0
**Last Updated**: 2024-01-20
**Next Review**: 2024-04-20