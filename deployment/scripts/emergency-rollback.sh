#!/bin/bash

# Laravel 2FA Enterprise Emergency Rollback System
# Automated disaster recovery and rollback procedures
# Version: 1.2.0
# Author: WebMonks Technologies

set -euo pipefail

# Configuration
NAMESPACE="${NAMESPACE:-laravel-2fa}"
MAX_ROLLBACK_TIME="${MAX_ROLLBACK_TIME:-600}"  # 10 minutes
BACKUP_RETENTION_DAYS="${BACKUP_RETENTION_DAYS:-30}"
ALERT_WEBHOOK_URL="${ALERT_WEBHOOK_URL:-}"

# Colors for output
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
NC='\033[0m'

# Logging functions
log_info() {
    echo -e "${BLUE}[INFO]${NC} $(date '+%Y-%m-%d %H:%M:%S') - $1"
    echo "[$(date '+%Y-%m-%d %H:%M:%S')] INFO: $1" >> /var/log/laravel-2fa-rollback.log
}

log_success() {
    echo -e "${GREEN}[SUCCESS]${NC} $(date '+%Y-%m-%d %H:%M:%S') - $1"
    echo "[$(date '+%Y-%m-%d %H:%M:%S')] SUCCESS: $1" >> /var/log/laravel-2fa-rollback.log
}

log_warning() {
    echo -e "${YELLOW}[WARNING]${NC} $(date '+%Y-%m-%d %H:%M:%S') - $1"
    echo "[$(date '+%Y-%m-%d %H:%M:%S')] WARNING: $1" >> /var/log/laravel-2fa-rollback.log
}

log_error() {
    echo -e "${RED}[ERROR]${NC} $(date '+%Y-%m-%d %H:%M:%S') - $1"
    echo "[$(date '+%Y-%m-%d %H:%M:%S')] ERROR: $1" >> /var/log/laravel-2fa-rollback.log
}

# Send alert notification
send_alert() {
    local severity="$1"
    local message="$2"
    local details="${3:-}"

    if [ -n "$ALERT_WEBHOOK_URL" ]; then
        local color="warning"
        local emoji="⚠️"

        case "$severity" in
            "critical")
                color="danger"
                emoji="🚨"
                ;;
            "success")
                color="good"
                emoji="✅"
                ;;
        esac

        local payload
        payload=$(cat <<EOF
{
  "text": "$emoji Laravel 2FA Emergency Rollback Alert",
  "attachments": [{
    "color": "$color",
    "fields": [
      {"title": "Severity", "value": "$severity", "short": true},
      {"title": "Environment", "value": "$NAMESPACE", "short": true},
      {"title": "Message", "value": "$message", "short": false}
    ]
  }]
}
EOF
        )

        if [ -n "$details" ]; then
            payload=$(echo "$payload" | jq --arg details "$details" '.attachments[0].fields += [{"title": "Details", "value": $details, "short": false}]')
        fi

        curl -X POST -H "Content-Type: application/json" -d "$payload" "$ALERT_WEBHOOK_URL" 2>/dev/null || true
    fi

    # Also log to syslog if available
    if command -v logger >/dev/null 2>&1; then
        logger -t laravel-2fa-rollback "[$severity] $message $details"
    fi
}

# Check prerequisites for rollback
check_prerequisites() {
    log_info "Checking rollback prerequisites..."

    # Check kubectl access
    if ! command -v kubectl >/dev/null 2>&1; then
        log_error "kubectl not found. Cannot proceed with rollback."
        send_alert "critical" "kubectl not available for rollback"
        exit 1
    fi

    # Check cluster connectivity
    if ! kubectl cluster-info >/dev/null 2>&1; then
        log_error "Cannot connect to Kubernetes cluster"
        send_alert "critical" "Kubernetes cluster unreachable"
        exit 1
    fi

    # Check namespace exists
    if ! kubectl get namespace "$NAMESPACE" >/dev/null 2>&1; then
        log_error "Namespace '$NAMESPACE' does not exist"
        send_alert "critical" "Target namespace not found: $NAMESPACE"
        exit 1
    fi

    log_success "Prerequisites check passed"
}

# Get current deployment state
get_deployment_state() {
    log_info "Analyzing current deployment state..."

    # Determine currently active deployment (blue/green)
    local active_deployment=""
    local service_selector=""

    if service_selector=$(kubectl get service laravel-2fa-service -n "$NAMESPACE" -o jsonpath='{.spec.selector.deployment-color}' 2>/dev/null); then
        active_deployment="$service_selector"
        log_info "Current active deployment: $active_deployment"
    else
        log_warning "Could not determine active deployment, assuming blue"
        active_deployment="blue"
    fi

    # Check deployment health
    local active_replicas=""
    local ready_replicas=""

    active_replicas=$(kubectl get deployment "laravel-2fa-$active_deployment" -n "$NAMESPACE" -o jsonpath='{.spec.replicas}' 2>/dev/null || echo "0")
    ready_replicas=$(kubectl get deployment "laravel-2fa-$active_deployment" -n "$NAMESPACE" -o jsonpath='{.status.readyReplicas}' 2>/dev/null || echo "0")

    log_info "Active deployment status: $ready_replicas/$active_replicas replicas ready"

    # Export state for other functions
    export CURRENT_ACTIVE_DEPLOYMENT="$active_deployment"
    export CURRENT_INACTIVE_DEPLOYMENT=$([ "$active_deployment" = "blue" ] && echo "green" || echo "blue")
    export CURRENT_READY_REPLICAS="$ready_replicas"
    export CURRENT_TOTAL_REPLICAS="$active_replicas"
}

# Determine rollback strategy
determine_rollback_strategy() {
    log_info "Determining optimal rollback strategy..."

    local strategy="blue_green"

    # Check if inactive deployment is available and healthy
    local inactive_replicas=""
    local inactive_ready=""

    inactive_replicas=$(kubectl get deployment "laravel-2fa-$CURRENT_INACTIVE_DEPLOYMENT" -n "$NAMESPACE" -o jsonpath='{.spec.replicas}' 2>/dev/null || echo "0")
    inactive_ready=$(kubectl get deployment "laravel-2fa-$CURRENT_INACTIVE_DEPLOYMENT" -n "$NAMESPACE" -o jsonpath='{.status.readyReplicas}' 2>/dev/null || echo "0")

    if [ "$inactive_replicas" -gt 0 ] && [ "$inactive_ready" -eq "$inactive_replicas" ]; then
        strategy="blue_green"
        log_info "Using blue-green rollback strategy (inactive deployment available)"
    else
        # Check for previous deployment in rollout history
        if kubectl rollout history deployment/"laravel-2fa-$CURRENT_ACTIVE_DEPLOYMENT" -n "$NAMESPACE" >/dev/null 2>&1; then
            strategy="rollout_undo"
            log_info "Using rollout undo strategy"
        else
            strategy="database_restore"
            log_warning "No healthy inactive deployment found, will attempt database restore"
        fi
    fi

    export ROLLBACK_STRATEGY="$strategy"
}

# Execute blue-green rollback
execute_blue_green_rollback() {
    log_info "Executing blue-green rollback..."

    # Scale up inactive deployment if needed
    local target_replicas="$CURRENT_TOTAL_REPLICAS"
    if [ "$target_replicas" -eq 0 ]; then
        target_replicas=3  # Default minimum
    fi

    log_info "Scaling up $CURRENT_INACTIVE_DEPLOYMENT deployment to $target_replicas replicas"
    kubectl scale deployment "laravel-2fa-$CURRENT_INACTIVE_DEPLOYMENT" --replicas="$target_replicas" -n "$NAMESPACE"

    # Wait for inactive deployment to be ready
    log_info "Waiting for $CURRENT_INACTIVE_DEPLOYMENT deployment to be ready..."
    local timeout=300
    local elapsed=0
    local check_interval=10

    while [ $elapsed -lt $timeout ]; do
        local ready_replicas=""
        ready_replicas=$(kubectl get deployment "laravel-2fa-$CURRENT_INACTIVE_DEPLOYMENT" -n "$NAMESPACE" -o jsonpath='{.status.readyReplicas}' 2>/dev/null || echo "0")

        if [ "$ready_replicas" -eq "$target_replicas" ]; then
            log_success "$CURRENT_INACTIVE_DEPLOYMENT deployment is ready"
            break
        fi

        log_info "Waiting for deployment... ($ready_replicas/$target_replicas ready, ${elapsed}s elapsed)"
        sleep $check_interval
        elapsed=$((elapsed + check_interval))
    done

    if [ $elapsed -ge $timeout ]; then
        log_error "Timeout waiting for $CURRENT_INACTIVE_DEPLOYMENT deployment to be ready"
        return 1
    fi

    # Switch traffic to inactive deployment
    log_info "Switching traffic to $CURRENT_INACTIVE_DEPLOYMENT deployment"
    kubectl patch service laravel-2fa-service -n "$NAMESPACE" \
        -p "{\"spec\":{\"selector\":{\"deployment-color\":\"$CURRENT_INACTIVE_DEPLOYMENT\"}}}"

    # Verify traffic switch
    local new_selector=""
    new_selector=$(kubectl get service laravel-2fa-service -n "$NAMESPACE" -o jsonpath='{.spec.selector.deployment-color}')

    if [ "$new_selector" = "$CURRENT_INACTIVE_DEPLOYMENT" ]; then
        log_success "Traffic successfully switched to $CURRENT_INACTIVE_DEPLOYMENT"

        # Scale down old deployment
        log_info "Scaling down old deployment: $CURRENT_ACTIVE_DEPLOYMENT"
        kubectl scale deployment "laravel-2fa-$CURRENT_ACTIVE_DEPLOYMENT" --replicas=0 -n "$NAMESPACE"

        return 0
    else
        log_error "Traffic switch verification failed"
        return 1
    fi
}

# Execute rollout undo rollback
execute_rollout_undo() {
    log_info "Executing rollout undo rollback..."

    # Get rollout history
    local history=""
    history=$(kubectl rollout history deployment/"laravel-2fa-$CURRENT_ACTIVE_DEPLOYMENT" -n "$NAMESPACE" 2>/dev/null || echo "")

    if [ -z "$history" ]; then
        log_error "No rollout history available"
        return 1
    fi

    log_info "Rolling back deployment to previous revision"
    kubectl rollout undo deployment/"laravel-2fa-$CURRENT_ACTIVE_DEPLOYMENT" -n "$NAMESPACE"

    # Wait for rollout to complete
    log_info "Waiting for rollout to complete..."
    if kubectl rollout status deployment/"laravel-2fa-$CURRENT_ACTIVE_DEPLOYMENT" -n "$NAMESPACE" --timeout=300s; then
        log_success "Rollout undo completed successfully"
        return 0
    else
        log_error "Rollout undo failed or timed out"
        return 1
    fi
}

# Create emergency database backup
create_emergency_backup() {
    log_info "Creating emergency database backup..."

    local backup_name="emergency-backup-$(date +%Y%m%d-%H%M%S)"
    local backup_job_name="emergency-backup-job-$(date +%s)"

    # Create backup job
    cat <<EOF | kubectl apply -f -
apiVersion: batch/v1
kind: Job
metadata:
  name: $backup_job_name
  namespace: $NAMESPACE
spec:
  template:
    spec:
      restartPolicy: Never
      containers:
      - name: mysql-backup
        image: mysql:8.0
        command:
        - /bin/sh
        - -c
        - |
          mysqldump \\
            --host=mysql-service \\
            --port=3306 \\
            --user=\$MYSQL_USER \\
            --password=\$MYSQL_PASSWORD \\
            --single-transaction \\
            --routines \\
            --triggers \\
            --all-databases | \\
          gzip > /backup/$backup_name.sql.gz
        env:
        - name: MYSQL_USER
          valueFrom:
            secretKeyRef:
              name: laravel-2fa-secrets
              key: DB_USERNAME
        - name: MYSQL_PASSWORD
          valueFrom:
            secretKeyRef:
              name: laravel-2fa-secrets
              key: DB_PASSWORD
        volumeMounts:
        - name: backup-storage
          mountPath: /backup
      volumes:
      - name: backup-storage
        persistentVolumeClaim:
          claimName: database-backups
EOF

    # Wait for backup job to complete
    log_info "Waiting for backup job to complete..."
    local timeout=600  # 10 minutes
    local elapsed=0

    while [ $elapsed -lt $timeout ]; do
        local job_status=""
        job_status=$(kubectl get job "$backup_job_name" -n "$NAMESPACE" -o jsonpath='{.status.conditions[0].type}' 2>/dev/null || echo "")

        if [ "$job_status" = "Complete" ]; then
            log_success "Emergency backup completed: $backup_name"
            kubectl delete job "$backup_job_name" -n "$NAMESPACE"
            export EMERGENCY_BACKUP_NAME="$backup_name"
            return 0
        elif [ "$job_status" = "Failed" ]; then
            log_error "Emergency backup job failed"
            kubectl logs job/"$backup_job_name" -n "$NAMESPACE" || true
            kubectl delete job "$backup_job_name" -n "$NAMESPACE"
            return 1
        fi

        sleep 10
        elapsed=$((elapsed + 10))
        log_info "Backup in progress... (${elapsed}s elapsed)"
    done

    log_error "Backup job timeout"
    kubectl delete job "$backup_job_name" -n "$NAMESPACE"
    return 1
}

# Restore from latest backup
restore_from_backup() {
    local backup_name="${1:-latest}"

    log_info "Initiating database restore from backup: $backup_name"

    # If backup_name is "latest", find the most recent backup
    if [ "$backup_name" = "latest" ]; then
        # This would require listing available backups from storage
        # For now, we'll use a placeholder
        backup_name="latest-available-backup"
        log_info "Using latest available backup: $backup_name"
    fi

    local restore_job_name="restore-job-$(date +%s)"

    # Create restore job
    cat <<EOF | kubectl apply -f -
apiVersion: batch/v1
kind: Job
metadata:
  name: $restore_job_name
  namespace: $NAMESPACE
spec:
  template:
    spec:
      restartPolicy: Never
      containers:
      - name: mysql-restore
        image: mysql:8.0
        command:
        - /bin/sh
        - -c
        - |
          if [ -f "/backup/$backup_name.sql.gz" ]; then
            gunzip -c /backup/$backup_name.sql.gz | \\
            mysql \\
              --host=mysql-service \\
              --port=3306 \\
              --user=\$MYSQL_USER \\
              --password=\$MYSQL_PASSWORD
            echo "Restore completed successfully"
          else
            echo "Backup file not found: /backup/$backup_name.sql.gz"
            exit 1
          fi
        env:
        - name: MYSQL_USER
          valueFrom:
            secretKeyRef:
              name: laravel-2fa-secrets
              key: DB_USERNAME
        - name: MYSQL_PASSWORD
          valueFrom:
            secretKeyRef:
              name: laravel-2fa-secrets
              key: DB_PASSWORD
        volumeMounts:
        - name: backup-storage
          mountPath: /backup
      volumes:
      - name: backup-storage
        persistentVolumeClaim:
          claimName: database-backups
EOF

    # Wait for restore job to complete
    log_info "Waiting for restore job to complete..."
    local timeout=900  # 15 minutes
    local elapsed=0

    while [ $elapsed -lt $timeout ]; do
        local job_status=""
        job_status=$(kubectl get job "$restore_job_name" -n "$NAMESPACE" -o jsonpath='{.status.conditions[0].type}' 2>/dev/null || echo "")

        if [ "$job_status" = "Complete" ]; then
            log_success "Database restore completed successfully"
            kubectl delete job "$restore_job_name" -n "$NAMESPACE"
            return 0
        elif [ "$job_status" = "Failed" ]; then
            log_error "Database restore job failed"
            kubectl logs job/"$restore_job_name" -n "$NAMESPACE" || true
            kubectl delete job "$restore_job_name" -n "$NAMESPACE"
            return 1
        fi

        sleep 15
        elapsed=$((elapsed + 15))
        log_info "Restore in progress... (${elapsed}s elapsed)"
    done

    log_error "Restore job timeout"
    kubectl delete job "$restore_job_name" -n "$NAMESPACE"
    return 1
}

# Validate rollback success
validate_rollback() {
    log_info "Validating rollback success..."

    # Wait for system to stabilize
    log_info "Waiting for system to stabilize..."
    sleep 30

    # Run health checks
    local health_check_script="$(dirname "$0")/health-check.sh"
    if [ -f "$health_check_script" ]; then
        log_info "Running health checks..."
        if bash "$health_check_script" --namespace "$NAMESPACE" --timeout 60; then
            log_success "Health checks passed after rollback"
            return 0
        else
            log_error "Health checks failed after rollback"
            return 1
        fi
    else
        log_warning "Health check script not found, performing basic validation"

        # Basic connectivity test
        local app_url="https://2fa.yourdomain.com"
        if [ -n "${BASE_URL:-}" ]; then
            app_url="$BASE_URL"
        fi

        if curl -f -s --max-time 30 "$app_url/health" >/dev/null; then
            log_success "Basic health check passed"
            return 0
        else
            log_error "Basic health check failed"
            return 1
        fi
    fi
}

# Clean up old backups
cleanup_old_backups() {
    log_info "Cleaning up old backups..."

    local cleanup_job_name="cleanup-job-$(date +%s)"

    cat <<EOF | kubectl apply -f -
apiVersion: batch/v1
kind: Job
metadata:
  name: $cleanup_job_name
  namespace: $NAMESPACE
spec:
  template:
    spec:
      restartPolicy: Never
      containers:
      - name: cleanup
        image: alpine:latest
        command:
        - /bin/sh
        - -c
        - |
          find /backup -name "*.sql.gz" -type f -mtime +$BACKUP_RETENTION_DAYS -delete
          find /backup -name "emergency-backup-*.sql.gz" -type f -mtime +7 -delete
          echo "Cleanup completed"
        volumeMounts:
        - name: backup-storage
          mountPath: /backup
      volumes:
      - name: backup-storage
        persistentVolumeClaim:
          claimName: database-backups
EOF

    # Wait briefly for cleanup to complete
    sleep 30
    kubectl delete job "$cleanup_job_name" -n "$NAMESPACE" 2>/dev/null || true

    log_info "Backup cleanup completed"
}

# Generate rollback report
generate_rollback_report() {
    local rollback_status="$1"
    local start_time="$2"
    local end_time="$(date +%s)"
    local duration=$((end_time - start_time))

    log_info "Generating rollback report..."

    local report_file="/tmp/rollback-report-$(date +%Y%m%d-%H%M%S).json"

    cat > "$report_file" << EOF
{
  "rollback_execution": {
    "timestamp": "$(date -u +%Y-%m-%dT%H:%M:%SZ)",
    "status": "$rollback_status",
    "duration_seconds": $duration,
    "strategy_used": "${ROLLBACK_STRATEGY:-unknown}",
    "namespace": "$NAMESPACE"
  },
  "deployment_state": {
    "original_active": "$CURRENT_ACTIVE_DEPLOYMENT",
    "rollback_target": "$CURRENT_INACTIVE_DEPLOYMENT",
    "original_replicas": "$CURRENT_TOTAL_REPLICAS",
    "ready_replicas": "$CURRENT_READY_REPLICAS"
  },
  "backup_info": {
    "emergency_backup_created": "${EMERGENCY_BACKUP_NAME:-none}",
    "restore_performed": "${RESTORE_PERFORMED:-false}"
  },
  "validation": {
    "health_checks_passed": "${HEALTH_CHECKS_PASSED:-false}",
    "system_operational": "${SYSTEM_OPERATIONAL:-false}"
  }
}
EOF

    log_info "Rollback report generated: $report_file"

    # Send comprehensive alert
    local alert_message="Emergency rollback $rollback_status"
    local alert_details="Strategy: ${ROLLBACK_STRATEGY}, Duration: ${duration}s"

    if [ "$rollback_status" = "SUCCESS" ]; then
        send_alert "success" "$alert_message" "$alert_details"
    else
        send_alert "critical" "$alert_message" "$alert_details"
    fi
}

# Main rollback execution function
execute_rollback() {
    local start_time="$(date +%s)"
    local rollback_success=false

    log_info "=== EMERGENCY ROLLBACK INITIATED ==="
    send_alert "critical" "Emergency rollback initiated" "Namespace: $NAMESPACE"

    # Step 1: Prerequisites check
    check_prerequisites

    # Step 2: Analyze current state
    get_deployment_state

    # Step 3: Create emergency backup
    if create_emergency_backup; then
        export EMERGENCY_BACKUP_CREATED=true
    else
        log_warning "Emergency backup failed, continuing with rollback"
        export EMERGENCY_BACKUP_CREATED=false
    fi

    # Step 4: Determine rollback strategy
    determine_rollback_strategy

    # Step 5: Execute rollback based on strategy
    case "$ROLLBACK_STRATEGY" in
        "blue_green")
            if execute_blue_green_rollback; then
                log_success "Blue-green rollback completed successfully"
                rollback_success=true
            else
                log_error "Blue-green rollback failed"
            fi
            ;;
        "rollout_undo")
            if execute_rollout_undo; then
                log_success "Rollout undo completed successfully"
                rollback_success=true
            else
                log_error "Rollout undo failed, attempting database restore"
                if restore_from_backup "latest"; then
                    export RESTORE_PERFORMED=true
                    log_success "Database restore completed"
                    rollback_success=true
                else
                    log_error "Database restore also failed"
                fi
            fi
            ;;
        "database_restore")
            if restore_from_backup "latest"; then
                export RESTORE_PERFORMED=true
                log_success "Database restore completed successfully"
                rollback_success=true
            else
                log_error "Database restore failed"
            fi
            ;;
    esac

    # Step 6: Validate rollback
    if [ "$rollback_success" = true ]; then
        if validate_rollback; then
            export HEALTH_CHECKS_PASSED=true
            export SYSTEM_OPERATIONAL=true
            log_success "=== ROLLBACK COMPLETED SUCCESSFULLY ==="
            generate_rollback_report "SUCCESS" "$start_time"
        else
            export HEALTH_CHECKS_PASSED=false
            export SYSTEM_OPERATIONAL=false
            log_error "Rollback validation failed"
            generate_rollback_report "PARTIAL_SUCCESS" "$start_time"
        fi
    else
        export HEALTH_CHECKS_PASSED=false
        export SYSTEM_OPERATIONAL=false
        log_error "=== ROLLBACK FAILED ==="
        generate_rollback_report "FAILED" "$start_time"
    fi

    # Step 7: Cleanup
    cleanup_old_backups

    return $([[ "$rollback_success" = true ]] && echo 0 || echo 1)
}

# Usage information
show_usage() {
    cat << EOF
Laravel 2FA Enterprise Emergency Rollback System v1.2.0

Usage: $0 [OPTIONS] [COMMAND]

Commands:
  rollback    Execute emergency rollback (default)
  status      Show current deployment status
  validate    Run post-rollback validation
  backup      Create emergency backup only
  restore     Restore from backup
  cleanup     Clean up old backups
  help        Show this help message

Options:
  --namespace NAMESPACE      Kubernetes namespace (default: laravel-2fa)
  --timeout SECONDS         Maximum rollback time (default: 600)
  --backup-retention DAYS   Backup retention period (default: 30)
  --webhook-url URL         Alert webhook URL
  --dry-run                 Show what would be done without executing

Environment Variables:
  NAMESPACE                 Override default namespace
  MAX_ROLLBACK_TIME        Override timeout
  BACKUP_RETENTION_DAYS    Override retention period
  ALERT_WEBHOOK_URL        Webhook URL for alerts

Examples:
  $0                        # Execute emergency rollback
  $0 status                 # Show deployment status
  $0 backup                 # Create emergency backup
  $0 --dry-run rollback     # Show rollback plan
EOF
}

# Main function
main() {
    local command="rollback"
    local dry_run=false

    # Parse command line arguments
    while [[ $# -gt 0 ]]; do
        case $1 in
            --namespace)
                NAMESPACE="$2"
                shift 2
                ;;
            --timeout)
                MAX_ROLLBACK_TIME="$2"
                shift 2
                ;;
            --backup-retention)
                BACKUP_RETENTION_DAYS="$2"
                shift 2
                ;;
            --webhook-url)
                ALERT_WEBHOOK_URL="$2"
                shift 2
                ;;
            --dry-run)
                dry_run=true
                shift
                ;;
            rollback|status|validate|backup|restore|cleanup|help)
                command="$1"
                shift
                ;;
            *)
                log_error "Unknown option: $1"
                show_usage
                exit 1
                ;;
        esac
    done

    # Create log directory if it doesn't exist
    mkdir -p "$(dirname "/var/log/laravel-2fa-rollback.log")" 2>/dev/null || true

    # Execute command
    case "$command" in
        "rollback")
            if [ "$dry_run" = true ]; then
                log_info "DRY RUN MODE - Would execute emergency rollback"
                check_prerequisites
                get_deployment_state
                determine_rollback_strategy
                log_info "Would use strategy: $ROLLBACK_STRATEGY"
                log_info "Current active: $CURRENT_ACTIVE_DEPLOYMENT"
                log_info "Would rollback to: $CURRENT_INACTIVE_DEPLOYMENT"
            else
                execute_rollback
            fi
            ;;
        "status")
            check_prerequisites
            get_deployment_state
            echo "Current active deployment: $CURRENT_ACTIVE_DEPLOYMENT"
            echo "Current inactive deployment: $CURRENT_INACTIVE_DEPLOYMENT"
            echo "Ready replicas: $CURRENT_READY_REPLICAS/$CURRENT_TOTAL_REPLICAS"
            ;;
        "validate")
            validate_rollback
            ;;
        "backup")
            check_prerequisites
            create_emergency_backup
            ;;
        "restore")
            check_prerequisites
            restore_from_backup "latest"
            ;;
        "cleanup")
            cleanup_old_backups
            ;;
        "help")
            show_usage
            ;;
        *)
            log_error "Unknown command: $command"
            show_usage
            exit 1
            ;;
    esac
}

# Execute main function if script is run directly
if [[ "${BASH_SOURCE[0]}" == "${0}" ]]; then
    main "$@"
fi