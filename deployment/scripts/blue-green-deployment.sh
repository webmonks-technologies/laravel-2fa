#!/bin/bash

# Laravel 2FA Enterprise Blue-Green Deployment Script
# Implements zero-downtime deployment using Kubernetes blue-green strategy
# Version: 1.2.0
# Author: WebMonks Technologies

set -euo pipefail

# Configuration
NAMESPACE="laravel-2fa"
APP_NAME="laravel-2fa"
NEW_IMAGE_TAG="${1:-latest}"
HEALTH_CHECK_TIMEOUT=300
ROLLBACK_TIMEOUT=600
PARALLEL_VALIDATION=true

# Colors for output
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
NC='\033[0m' # No Color

# Logging functions
log_info() {
    echo -e "${BLUE}[INFO]${NC} $(date '+%Y-%m-%d %H:%M:%S') - $1"
}

log_success() {
    echo -e "${GREEN}[SUCCESS]${NC} $(date '+%Y-%m-%d %H:%M:%S') - $1"
}

log_warning() {
    echo -e "${YELLOW}[WARNING]${NC} $(date '+%Y-%m-%d %H:%M:%S') - $1"
}

log_error() {
    echo -e "${RED}[ERROR]${NC} $(date '+%Y-%m-%d %H:%M:%S') - $1"
}

# Cleanup function for emergency rollback
cleanup() {
    local exit_code=$?
    if [ $exit_code -ne 0 ]; then
        log_error "Deployment failed with exit code $exit_code"
        log_info "Initiating emergency rollback..."
        emergency_rollback
    fi
}

trap cleanup EXIT

# Check prerequisites
check_prerequisites() {
    log_info "Checking deployment prerequisites..."

    # Check kubectl
    if ! command -v kubectl &> /dev/null; then
        log_error "kubectl is not installed or not in PATH"
        exit 1
    fi

    # Check cluster connectivity
    if ! kubectl cluster-info &> /dev/null; then
        log_error "Cannot connect to Kubernetes cluster"
        exit 1
    fi

    # Check namespace exists
    if ! kubectl get namespace "$NAMESPACE" &> /dev/null; then
        log_error "Namespace '$NAMESPACE' does not exist"
        exit 1
    fi

    # Check required deployments exist
    for deployment in "${APP_NAME}-blue" "${APP_NAME}-green"; do
        if ! kubectl get deployment "$deployment" -n "$NAMESPACE" &> /dev/null; then
            log_error "Deployment '$deployment' does not exist in namespace '$NAMESPACE'"
            exit 1
        fi
    done

    log_success "Prerequisites check passed"
}

# Determine current active deployment (blue or green)
get_active_deployment() {
    local current_selector
    current_selector=$(kubectl get service "${APP_NAME}-service" -n "$NAMESPACE" -o jsonpath='{.spec.selector.deployment-color}' 2>/dev/null || echo "blue")
    echo "$current_selector"
}

# Get inactive deployment (opposite of active)
get_inactive_deployment() {
    local active_deployment="$1"
    if [ "$active_deployment" = "blue" ]; then
        echo "green"
    else
        echo "blue"
    fi
}

# Pre-deployment validation
validate_pre_deployment() {
    log_info "Running pre-deployment validation..."

    # Check image exists and is pullable
    log_info "Validating image: $NEW_IMAGE_TAG"
    if ! kubectl run temp-image-check --image="webmonks/laravel-2fa:$NEW_IMAGE_TAG" --rm -i --restart=Never --command -- echo "Image check successful" -n "$NAMESPACE" &> /dev/null; then
        log_error "Image 'webmonks/laravel-2fa:$NEW_IMAGE_TAG' cannot be pulled"
        exit 1
    fi

    # Validate database connectivity
    log_info "Validating database connectivity..."
    if ! kubectl exec -n "$NAMESPACE" deployment/"${APP_NAME}-blue" -- php artisan db:show &> /dev/null; then
        log_error "Database connectivity check failed"
        exit 1
    fi

    # Check Redis connectivity
    log_info "Validating Redis connectivity..."
    if ! kubectl exec -n "$NAMESPACE" deployment/"${APP_NAME}-blue" -- php artisan redis:ping &> /dev/null; then
        log_error "Redis connectivity check failed"
        exit 1
    fi

    # Validate current deployment health
    log_info "Validating current deployment health..."
    if ! validate_deployment_health "$(get_active_deployment)"; then
        log_error "Current deployment is not healthy, aborting deployment"
        exit 1
    fi

    log_success "Pre-deployment validation passed"
}

# Run database migrations
run_migrations() {
    log_info "Running zero-downtime database migrations..."

    # Use the zero-downtime migration script
    local migration_job="migration-job-$(date +%s)"

    kubectl create job "$migration_job" -n "$NAMESPACE" \
        --image="webmonks/laravel-2fa:$NEW_IMAGE_TAG" \
        --restart=Never \
        --command -- php /var/www/html/deployment/scripts/zero-downtime-migration.php

    # Wait for migration to complete
    log_info "Waiting for migrations to complete..."
    local timeout=1800  # 30 minutes
    local elapsed=0

    while [ $elapsed -lt $timeout ]; do
        local job_status
        job_status=$(kubectl get job "$migration_job" -n "$NAMESPACE" -o jsonpath='{.status.conditions[0].type}' 2>/dev/null || echo "")

        if [ "$job_status" = "Complete" ]; then
            log_success "Migrations completed successfully"
            kubectl delete job "$migration_job" -n "$NAMESPACE"
            return 0
        elif [ "$job_status" = "Failed" ]; then
            log_error "Migrations failed"
            kubectl logs job/"$migration_job" -n "$NAMESPACE"
            kubectl delete job "$migration_job" -n "$NAMESPACE"
            exit 1
        fi

        sleep 10
        elapsed=$((elapsed + 10))
        log_info "Migration in progress... (${elapsed}s elapsed)"
    done

    log_error "Migration timeout exceeded"
    kubectl delete job "$migration_job" -n "$NAMESPACE"
    exit 1
}

# Deploy to inactive environment
deploy_inactive_environment() {
    local active_deployment="$1"
    local inactive_deployment="$2"

    log_info "Deploying to inactive environment: $inactive_deployment"

    # Update deployment image
    kubectl set image deployment/"${APP_NAME}-${inactive_deployment}" \
        "${APP_NAME}-app=webmonks/laravel-2fa:$NEW_IMAGE_TAG" \
        -n "$NAMESPACE"

    # Scale up inactive deployment
    log_info "Scaling up $inactive_deployment deployment..."
    local active_replicas
    active_replicas=$(kubectl get deployment "${APP_NAME}-${active_deployment}" -n "$NAMESPACE" -o jsonpath='{.spec.replicas}')
    kubectl scale deployment "${APP_NAME}-${inactive_deployment}" --replicas="$active_replicas" -n "$NAMESPACE"

    # Wait for rollout to complete
    log_info "Waiting for rollout to complete..."
    if ! kubectl rollout status deployment/"${APP_NAME}-${inactive_deployment}" -n "$NAMESPACE" --timeout=600s; then
        log_error "Rollout failed for $inactive_deployment deployment"
        exit 1
    fi

    log_success "Deployment to $inactive_deployment completed"
}

# Validate deployment health
validate_deployment_health() {
    local deployment_color="$1"
    local max_attempts=30
    local attempt=1

    log_info "Validating health of $deployment_color deployment..."

    while [ $attempt -le $max_attempts ]; do
        local ready_replicas
        ready_replicas=$(kubectl get deployment "${APP_NAME}-${deployment_color}" -n "$NAMESPACE" -o jsonpath='{.status.readyReplicas}' 2>/dev/null || echo "0")
        local desired_replicas
        desired_replicas=$(kubectl get deployment "${APP_NAME}-${deployment_color}" -n "$NAMESPACE" -o jsonpath='{.spec.replicas}')

        if [ "$ready_replicas" = "$desired_replicas" ] && [ "$ready_replicas" -gt 0 ]; then
            # Perform health checks on pods
            if validate_pod_health "$deployment_color"; then
                log_success "$deployment_color deployment is healthy"
                return 0
            fi
        fi

        log_info "Health check attempt $attempt/$max_attempts for $deployment_color..."
        sleep 10
        attempt=$((attempt + 1))
    done

    log_error "$deployment_color deployment health validation failed"
    return 1
}

# Validate individual pod health
validate_pod_health() {
    local deployment_color="$1"
    local pods
    pods=$(kubectl get pods -n "$NAMESPACE" -l "deployment-color=$deployment_color" -o jsonpath='{.items[*].metadata.name}')

    for pod in $pods; do
        log_info "Checking health of pod: $pod"

        # Check pod status
        local pod_status
        pod_status=$(kubectl get pod "$pod" -n "$NAMESPACE" -o jsonpath='{.status.phase}')
        if [ "$pod_status" != "Running" ]; then
            log_error "Pod $pod is not running (status: $pod_status)"
            return 1
        fi

        # Check readiness probe
        local ready
        ready=$(kubectl get pod "$pod" -n "$NAMESPACE" -o jsonpath='{.status.containerStatuses[0].ready}')
        if [ "$ready" != "true" ]; then
            log_error "Pod $pod is not ready"
            return 1
        fi

        # Perform application health check
        if ! kubectl exec "$pod" -n "$NAMESPACE" -- curl -f http://localhost/health &> /dev/null; then
            log_error "Health endpoint check failed for pod $pod"
            return 1
        fi
    done

    return 0
}

# Run comprehensive validation tests
run_validation_tests() {
    local deployment_color="$1"

    log_info "Running comprehensive validation tests on $deployment_color deployment..."

    # Create a temporary service for testing
    local test_service="${APP_NAME}-${deployment_color}-test"
    kubectl expose deployment "${APP_NAME}-${deployment_color}" \
        --name="$test_service" \
        --port=80 \
        --target-port=80 \
        --type=ClusterIP \
        -n "$NAMESPACE"

    # Run validation tests
    local validation_passed=true

    # Test 1: Health endpoint
    log_info "Testing health endpoint..."
    if ! kubectl run test-health-${deployment_color} --rm -i --restart=Never \
        --image=curlimages/curl:latest \
        --command -n "$NAMESPACE" -- \
        curl -f "http://${test_service}/health"; then
        log_error "Health endpoint test failed"
        validation_passed=false
    fi

    # Test 2: Readiness endpoint
    log_info "Testing readiness endpoint..."
    if ! kubectl run test-ready-${deployment_color} --rm -i --restart=Never \
        --image=curlimages/curl:latest \
        --command -n "$NAMESPACE" -- \
        curl -f "http://${test_service}/ready"; then
        log_error "Readiness endpoint test failed"
        validation_passed=false
    fi

    # Test 3: API endpoint
    log_info "Testing API endpoint..."
    if ! kubectl run test-api-${deployment_color} --rm -i --restart=Never \
        --image=curlimages/curl:latest \
        --command -n "$NAMESPACE" -- \
        curl -f "http://${test_service}/api/health"; then
        log_error "API endpoint test failed"
        validation_passed=false
    fi

    # Test 4: Database connectivity
    log_info "Testing database connectivity..."
    if ! kubectl exec deployment/"${APP_NAME}-${deployment_color}" -n "$NAMESPACE" -- \
        php artisan db:show &> /dev/null; then
        log_error "Database connectivity test failed"
        validation_passed=false
    fi

    # Test 5: Cache connectivity
    log_info "Testing cache connectivity..."
    if ! kubectl exec deployment/"${APP_NAME}-${deployment_color}" -n "$NAMESPACE" -- \
        php artisan cache:status &> /dev/null; then
        log_error "Cache connectivity test failed"
        validation_passed=false
    fi

    # Clean up test service
    kubectl delete service "$test_service" -n "$NAMESPACE"

    if [ "$validation_passed" = true ]; then
        log_success "All validation tests passed for $deployment_color"
        return 0
    else
        log_error "Validation tests failed for $deployment_color"
        return 1
    fi
}

# Switch traffic to new deployment
switch_traffic() {
    local new_deployment="$1"

    log_info "Switching traffic to $new_deployment deployment..."

    # Update service selector
    kubectl patch service "${APP_NAME}-service" -n "$NAMESPACE" \
        -p "{\"spec\":{\"selector\":{\"deployment-color\":\"$new_deployment\"}}}"

    # Verify service update
    local updated_selector
    updated_selector=$(kubectl get service "${APP_NAME}-service" -n "$NAMESPACE" -o jsonpath='{.spec.selector.deployment-color}')
    if [ "$updated_selector" != "$new_deployment" ]; then
        log_error "Failed to update service selector"
        exit 1
    fi

    log_success "Traffic switched to $new_deployment deployment"
}

# Monitor post-switch metrics
monitor_post_switch() {
    local new_deployment="$1"
    local monitor_duration=300  # 5 minutes

    log_info "Monitoring post-switch metrics for $monitor_duration seconds..."

    local start_time
    start_time=$(date +%s)
    local end_time=$((start_time + monitor_duration))

    while [ "$(date +%s)" -lt $end_time ]; do
        # Check error rate
        local error_count
        error_count=$(kubectl logs -l "deployment-color=$new_deployment" -n "$NAMESPACE" --since=60s | grep -c "ERROR" || echo "0")

        if [ "$error_count" -gt 10 ]; then
            log_warning "High error rate detected: $error_count errors in last 60 seconds"
        fi

        # Check pod health
        if ! validate_deployment_health "$new_deployment"; then
            log_error "Post-switch health check failed"
            return 1
        fi

        local elapsed=$(($(date +%s) - start_time))
        log_info "Monitoring... ${elapsed}s elapsed"
        sleep 30
    done

    log_success "Post-switch monitoring completed successfully"
    return 0
}

# Scale down old deployment
scale_down_old_deployment() {
    local old_deployment="$1"

    log_info "Scaling down old deployment: $old_deployment"
    kubectl scale deployment "${APP_NAME}-${old_deployment}" --replicas=0 -n "$NAMESPACE"

    # Wait for scale down
    kubectl rollout status deployment/"${APP_NAME}-${old_deployment}" -n "$NAMESPACE" --timeout=300s

    log_success "Old deployment $old_deployment scaled down"
}

# Emergency rollback function
emergency_rollback() {
    log_error "Executing emergency rollback..."

    local current_active
    current_active=$(get_active_deployment)
    local rollback_target
    rollback_target=$(get_inactive_deployment "$current_active")

    # Check if rollback target has any replicas
    local rollback_replicas
    rollback_replicas=$(kubectl get deployment "${APP_NAME}-${rollback_target}" -n "$NAMESPACE" -o jsonpath='{.spec.replicas}')

    if [ "$rollback_replicas" -eq 0 ]; then
        log_info "Scaling up rollback target: $rollback_target"
        kubectl scale deployment "${APP_NAME}-${rollback_target}" --replicas=3 -n "$NAMESPACE"
        kubectl rollout status deployment/"${APP_NAME}-${rollback_target}" -n "$NAMESPACE" --timeout=300s
    fi

    # Switch traffic back
    log_info "Switching traffic back to $rollback_target"
    kubectl patch service "${APP_NAME}-service" -n "$NAMESPACE" \
        -p "{\"spec\":{\"selector\":{\"deployment-color\":\"$rollback_target\"}}}"

    log_success "Emergency rollback completed"
}

# Main deployment function
main() {
    log_info "Starting Laravel 2FA Enterprise Blue-Green Deployment v1.2.0"
    log_info "Target image: webmonks/laravel-2fa:$NEW_IMAGE_TAG"

    # Step 1: Prerequisites check
    check_prerequisites

    # Step 2: Pre-deployment validation
    validate_pre_deployment

    # Step 3: Determine active/inactive deployments
    local active_deployment
    active_deployment=$(get_active_deployment)
    local inactive_deployment
    inactive_deployment=$(get_inactive_deployment "$active_deployment")

    log_info "Active deployment: $active_deployment"
    log_info "Inactive deployment: $inactive_deployment"

    # Step 4: Run migrations
    run_migrations

    # Step 5: Deploy to inactive environment
    deploy_inactive_environment "$active_deployment" "$inactive_deployment"

    # Step 6: Validate new deployment
    if ! validate_deployment_health "$inactive_deployment"; then
        log_error "New deployment validation failed, aborting"
        exit 1
    fi

    # Step 7: Run comprehensive tests
    if ! run_validation_tests "$inactive_deployment"; then
        log_error "Validation tests failed, aborting"
        exit 1
    fi

    # Step 8: Switch traffic
    switch_traffic "$inactive_deployment"

    # Step 9: Monitor post-switch
    if ! monitor_post_switch "$inactive_deployment"; then
        log_error "Post-switch monitoring failed, initiating rollback"
        switch_traffic "$active_deployment"
        exit 1
    fi

    # Step 10: Scale down old deployment
    scale_down_old_deployment "$active_deployment"

    # Step 11: Update HPA for new deployment
    log_info "Updating HPA for new active deployment..."
    kubectl patch hpa "${APP_NAME}-${inactive_deployment}-hpa" -n "$NAMESPACE" \
        -p '{"spec":{"minReplicas":3}}'
    kubectl patch hpa "${APP_NAME}-${active_deployment}-hpa" -n "$NAMESPACE" \
        -p '{"spec":{"minReplicas":0}}'

    log_success "Blue-Green deployment completed successfully!"
    log_success "New active deployment: $inactive_deployment"
    log_info "Previous deployment $active_deployment is now inactive and scaled to 0"
}

# Execute main function
main "$@"