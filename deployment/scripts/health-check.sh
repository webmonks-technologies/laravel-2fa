#!/bin/bash

# Laravel 2FA Enterprise Health Check Script
# Comprehensive health validation for production environments
# Version: 1.2.0
# Author: WebMonks Technologies

set -euo pipefail

# Configuration
NAMESPACE="${NAMESPACE:-laravel-2fa}"
BASE_URL="${BASE_URL:-https://2fa.yourdomain.com}"
TIMEOUT="${TIMEOUT:-30}"
MAX_RETRIES="${MAX_RETRIES:-3}"
VERBOSE="${VERBOSE:-false}"

# Colors for output
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
NC='\033[0m'

# Health check results
HEALTH_CHECKS=()
FAILED_CHECKS=()

# Logging functions
log_info() {
    echo -e "${BLUE}[INFO]${NC} $(date '+%Y-%m-%d %H:%M:%S') - $1"
}

log_success() {
    echo -e "${GREEN}[PASS]${NC} $(date '+%Y-%m-%d %H:%M:%S') - $1"
}

log_warning() {
    echo -e "${YELLOW}[WARN]${NC} $(date '+%Y-%m-%d %H:%M:%S') - $1"
}

log_error() {
    echo -e "${RED}[FAIL]${NC} $(date '+%Y-%m-%d %H:%M:%S') - $1"
}

# Record health check result
record_check() {
    local check_name="$1"
    local status="$2"
    local details="$3"

    HEALTH_CHECKS+=("$check_name:$status:$details")

    if [ "$status" = "FAIL" ]; then
        FAILED_CHECKS+=("$check_name")
        log_error "$check_name: $details"
    else
        log_success "$check_name: $details"
    fi
}

# Retry function for HTTP requests
retry_request() {
    local url="$1"
    local expected_code="${2:-200}"
    local retries=0

    while [ $retries -lt $MAX_RETRIES ]; do
        if [ "$VERBOSE" = "true" ]; then
            log_info "Attempting request to $url (attempt $((retries + 1))/$MAX_RETRIES)"
        fi

        local response
        local http_code

        response=$(curl -s -w "HTTPSTATUS:%{http_code}" --max-time $TIMEOUT "$url" 2>/dev/null || echo "HTTPSTATUS:000")
        http_code=$(echo "$response" | sed -n 's/.*HTTPSTATUS:\([0-9]\{3\}\).*/\1/p')

        if [ "$http_code" = "$expected_code" ]; then
            echo "$response" | sed 's/HTTPSTATUS:[0-9]\{3\}$//'
            return 0
        fi

        retries=$((retries + 1))
        if [ $retries -lt $MAX_RETRIES ]; then
            sleep 2
        fi
    done

    return 1
}

# Check application health endpoint
check_app_health() {
    log_info "Checking application health endpoint..."

    local health_url="$BASE_URL/health"
    local response

    if response=$(retry_request "$health_url" 200); then
        # Parse health response if it's JSON
        if echo "$response" | jq . >/dev/null 2>&1; then
            local status
            status=$(echo "$response" | jq -r '.status // "unknown"')
            if [ "$status" = "ok" ] || [ "$status" = "healthy" ]; then
                record_check "app_health" "PASS" "Application health check passed"
            else
                record_check "app_health" "FAIL" "Application health status: $status"
            fi
        else
            # Simple text response
            if echo "$response" | grep -q "healthy"; then
                record_check "app_health" "PASS" "Application health check passed"
            else
                record_check "app_health" "FAIL" "Unexpected health response: $response"
            fi
        fi
    else
        record_check "app_health" "FAIL" "Health endpoint unreachable or returned non-200 status"
    fi
}

# Check readiness endpoint
check_app_readiness() {
    log_info "Checking application readiness endpoint..."

    local ready_url="$BASE_URL/ready"
    local response

    if response=$(retry_request "$ready_url" 200); then
        record_check "app_readiness" "PASS" "Application readiness check passed"
    else
        record_check "app_readiness" "FAIL" "Readiness endpoint unreachable"
    fi
}

# Check API health
check_api_health() {
    log_info "Checking API health..."

    local api_url="$BASE_URL/api/health"
    local response

    if response=$(retry_request "$api_url" 200); then
        if echo "$response" | jq . >/dev/null 2>&1; then
            local api_status
            api_status=$(echo "$response" | jq -r '.api_status // "unknown"')
            if [ "$api_status" = "ok" ] || [ "$api_status" = "healthy" ]; then
                record_check "api_health" "PASS" "API health check passed"
            else
                record_check "api_health" "FAIL" "API health status: $api_status"
            fi
        else
            record_check "api_health" "PASS" "API health check passed (non-JSON response)"
        fi
    else
        record_check "api_health" "FAIL" "API health endpoint unreachable"
    fi
}

# Check database connectivity
check_database() {
    log_info "Checking database connectivity..."

    # Check via Kubernetes if available
    if command -v kubectl >/dev/null 2>&1; then
        local db_check_result
        if db_check_result=$(kubectl exec -n "$NAMESPACE" deployment/laravel-2fa-blue -- php artisan db:show 2>/dev/null); then
            record_check "database" "PASS" "Database connectivity verified"
        else
            record_check "database" "FAIL" "Database connectivity failed"
        fi
    else
        # Fallback to HTTP endpoint check
        local db_url="$BASE_URL/api/health/database"
        if retry_request "$db_url" 200 >/dev/null; then
            record_check "database" "PASS" "Database health via API endpoint"
        else
            record_check "database" "FAIL" "Database health check via API failed"
        fi
    fi
}

# Check Redis connectivity
check_redis() {
    log_info "Checking Redis connectivity..."

    if command -v kubectl >/dev/null 2>&1; then
        local redis_check_result
        if redis_check_result=$(kubectl exec -n "$NAMESPACE" deployment/laravel-2fa-blue -- php artisan redis:ping 2>/dev/null); then
            record_check "redis" "PASS" "Redis connectivity verified"
        else
            record_check "redis" "FAIL" "Redis connectivity failed"
        fi
    else
        # Fallback to cache health endpoint
        local cache_url="$BASE_URL/api/health/cache"
        if retry_request "$cache_url" 200 >/dev/null; then
            record_check "redis" "PASS" "Redis health via API endpoint"
        else
            record_check "redis" "FAIL" "Redis health check via API failed"
        fi
    fi
}

# Check queue system
check_queues() {
    log_info "Checking queue system..."

    if command -v kubectl >/dev/null 2>&1; then
        # Check queue worker status
        local worker_status
        worker_status=$(kubectl get pods -n "$NAMESPACE" -l app.kubernetes.io/name=laravel-2fa-worker --no-headers | awk '{print $3}' | grep -c "Running" || echo "0")

        if [ "$worker_status" -gt 0 ]; then
            # Check queue depth
            local queue_depth
            if queue_depth=$(kubectl exec -n "$NAMESPACE" deployment/laravel-2fa-worker -- php artisan queue:monitor --once 2>/dev/null); then
                record_check "queues" "PASS" "Queue workers running and healthy"
            else
                record_check "queues" "FAIL" "Queue monitoring failed"
            fi
        else
            record_check "queues" "FAIL" "No running queue workers found"
        fi
    else
        # Fallback to API endpoint
        local queue_url="$BASE_URL/api/health/queues"
        if retry_request "$queue_url" 200 >/dev/null; then
            record_check "queues" "PASS" "Queue health via API endpoint"
        else
            record_check "queues" "FAIL" "Queue health check via API failed"
        fi
    fi
}

# Check 2FA functionality
check_2fa_functionality() {
    log_info "Checking 2FA functionality..."

    local twofa_url="$BASE_URL/api/health/2fa"
    local response

    if response=$(retry_request "$twofa_url" 200); then
        if echo "$response" | jq . >/dev/null 2>&1; then
            local methods_enabled
            methods_enabled=$(echo "$response" | jq -r '.methods_available // []' | jq length)

            if [ "$methods_enabled" -gt 0 ]; then
                record_check "2fa_functionality" "PASS" "$methods_enabled 2FA methods available"
            else
                record_check "2fa_functionality" "FAIL" "No 2FA methods available"
            fi
        else
            record_check "2fa_functionality" "PASS" "2FA health check passed"
        fi
    else
        record_check "2fa_functionality" "FAIL" "2FA health endpoint unreachable"
    fi
}

# Check SSL certificate
check_ssl_certificate() {
    log_info "Checking SSL certificate..."

    local domain
    domain=$(echo "$BASE_URL" | sed 's|https\?://||' | cut -d'/' -f1)

    if command -v openssl >/dev/null 2>&1; then
        local cert_info
        if cert_info=$(echo | openssl s_client -servername "$domain" -connect "$domain:443" 2>/dev/null | openssl x509 -noout -dates 2>/dev/null); then
            local expiry_date
            expiry_date=$(echo "$cert_info" | grep "notAfter" | cut -d'=' -f2)

            local expiry_timestamp
            expiry_timestamp=$(date -d "$expiry_date" +%s 2>/dev/null || date -j -f "%b %d %T %Y %Z" "$expiry_date" +%s 2>/dev/null || echo "0")

            local current_timestamp
            current_timestamp=$(date +%s)

            local days_until_expiry
            days_until_expiry=$(( (expiry_timestamp - current_timestamp) / 86400 ))

            if [ "$days_until_expiry" -gt 7 ]; then
                record_check "ssl_certificate" "PASS" "SSL certificate valid for $days_until_expiry days"
            elif [ "$days_until_expiry" -gt 0 ]; then
                record_check "ssl_certificate" "WARN" "SSL certificate expires in $days_until_expiry days"
            else
                record_check "ssl_certificate" "FAIL" "SSL certificate has expired"
            fi
        else
            record_check "ssl_certificate" "FAIL" "Could not retrieve SSL certificate information"
        fi
    else
        record_check "ssl_certificate" "WARN" "OpenSSL not available, skipping SSL check"
    fi
}

# Check external dependencies
check_external_dependencies() {
    log_info "Checking external dependencies..."

    # SMTP server check (if configured)
    local smtp_host="${SMTP_HOST:-smtp.yourdomain.com}"
    local smtp_port="${SMTP_PORT:-587}"

    if command -v nc >/dev/null 2>&1; then
        if timeout 5 nc -z "$smtp_host" "$smtp_port" >/dev/null 2>&1; then
            record_check "smtp_connectivity" "PASS" "SMTP server reachable"
        else
            record_check "smtp_connectivity" "FAIL" "SMTP server unreachable"
        fi
    fi

    # DNS resolution check
    if command -v nslookup >/dev/null 2>&1; then
        local domain
        domain=$(echo "$BASE_URL" | sed 's|https\?://||' | cut -d'/' -f1)

        if nslookup "$domain" >/dev/null 2>&1; then
            record_check "dns_resolution" "PASS" "DNS resolution working"
        else
            record_check "dns_resolution" "FAIL" "DNS resolution failed"
        fi
    fi
}

# Check Kubernetes pod health
check_pod_health() {
    log_info "Checking Kubernetes pod health..."

    if ! command -v kubectl >/dev/null 2>&1; then
        record_check "pod_health" "WARN" "kubectl not available, skipping pod health checks"
        return
    fi

    # Check application pods
    local app_pods_ready
    app_pods_ready=$(kubectl get pods -n "$NAMESPACE" -l app.kubernetes.io/name=laravel-2fa --no-headers | awk '$3=="Running" && $2~/^[0-9]+\/[0-9]+$/ {split($2,a,"/"); if(a[1]==a[2]) print $1}' | wc -l)

    local total_app_pods
    total_app_pods=$(kubectl get pods -n "$NAMESPACE" -l app.kubernetes.io/name=laravel-2fa --no-headers | wc -l)

    if [ "$app_pods_ready" -eq "$total_app_pods" ] && [ "$app_pods_ready" -gt 0 ]; then
        record_check "app_pods" "PASS" "$app_pods_ready/$total_app_pods application pods ready"
    else
        record_check "app_pods" "FAIL" "$app_pods_ready/$total_app_pods application pods ready"
    fi

    # Check worker pods
    local worker_pods_ready
    worker_pods_ready=$(kubectl get pods -n "$NAMESPACE" -l app.kubernetes.io/name=laravel-2fa-worker --no-headers | awk '$3=="Running"' | wc -l)

    if [ "$worker_pods_ready" -gt 0 ]; then
        record_check "worker_pods" "PASS" "$worker_pods_ready worker pods running"
    else
        record_check "worker_pods" "FAIL" "No worker pods running"
    fi
}

# Check resource usage
check_resource_usage() {
    log_info "Checking resource usage..."

    if ! command -v kubectl >/dev/null 2>&1; then
        record_check "resource_usage" "WARN" "kubectl not available, skipping resource checks"
        return
    fi

    # Check if metrics server is available
    if ! kubectl top nodes >/dev/null 2>&1; then
        record_check "resource_usage" "WARN" "Metrics server unavailable, skipping resource checks"
        return
    fi

    # Check CPU and memory usage for application pods
    local resource_usage
    if resource_usage=$(kubectl top pods -n "$NAMESPACE" -l app.kubernetes.io/name=laravel-2fa --no-headers 2>/dev/null); then
        local high_cpu_pods
        high_cpu_pods=$(echo "$resource_usage" | awk '$2 ~ /[0-9]+m/ {gsub(/m/, "", $2); if($2 > 800) print $1}' | wc -l)

        local high_memory_pods
        high_memory_pods=$(echo "$resource_usage" | awk '$3 ~ /[0-9]+Mi/ {gsub(/Mi/, "", $3); if($3 > 800) print $1}' | wc -l)

        if [ "$high_cpu_pods" -eq 0 ] && [ "$high_memory_pods" -eq 0 ]; then
            record_check "resource_usage" "PASS" "Resource usage within normal limits"
        else
            record_check "resource_usage" "WARN" "$high_cpu_pods pods with high CPU, $high_memory_pods pods with high memory"
        fi
    else
        record_check "resource_usage" "WARN" "Could not retrieve pod resource usage"
    fi
}

# Main health check execution
run_health_checks() {
    log_info "Starting comprehensive health checks for Laravel 2FA Enterprise v1.2"
    log_info "Target URL: $BASE_URL"
    log_info "Namespace: $NAMESPACE"
    echo ""

    # Core application checks
    check_app_health
    check_app_readiness
    check_api_health

    # Infrastructure checks
    check_database
    check_redis
    check_queues

    # Feature-specific checks
    check_2fa_functionality

    # Security checks
    check_ssl_certificate

    # External dependency checks
    check_external_dependencies

    # Kubernetes-specific checks
    check_pod_health
    check_resource_usage

    echo ""
    log_info "Health checks completed"
}

# Generate health report
generate_report() {
    echo ""
    echo "=================================="
    echo "HEALTH CHECK SUMMARY REPORT"
    echo "=================================="
    echo "Timestamp: $(date)"
    echo "Target: $BASE_URL"
    echo "Namespace: $NAMESPACE"
    echo ""

    local total_checks=${#HEALTH_CHECKS[@]}
    local failed_checks=${#FAILED_CHECKS[@]}
    local passed_checks=$((total_checks - failed_checks))

    echo "Total Checks: $total_checks"
    echo "Passed: $passed_checks"
    echo "Failed: $failed_checks"
    echo ""

    if [ $failed_checks -eq 0 ]; then
        echo "🎉 ALL HEALTH CHECKS PASSED!"
        echo "System is healthy and ready for operation."
    else
        echo "❌ HEALTH CHECK FAILURES DETECTED:"
        echo ""
        for check in "${FAILED_CHECKS[@]}"; do
            echo "- $check"
        done
        echo ""
        echo "Please investigate the failed checks before proceeding."
    fi

    echo ""
    echo "Detailed Results:"
    echo "-----------------"
    for check_result in "${HEALTH_CHECKS[@]}"; do
        IFS=':' read -r check_name status details <<< "$check_result"
        printf "%-25s %-6s %s\n" "$check_name" "$status" "$details"
    done

    echo ""
    echo "=================================="
}

# Export results to JSON format
export_json_report() {
    local output_file="${1:-health-check-report.json}"

    cat > "$output_file" << EOF
{
  "timestamp": "$(date -u +%Y-%m-%dT%H:%M:%SZ)",
  "target_url": "$BASE_URL",
  "namespace": "$NAMESPACE",
  "summary": {
    "total_checks": ${#HEALTH_CHECKS[@]},
    "passed_checks": $((${#HEALTH_CHECKS[@]} - ${#FAILED_CHECKS[@]})),
    "failed_checks": ${#FAILED_CHECKS[@]},
    "overall_status": "$([ ${#FAILED_CHECKS[@]} -eq 0 ] && echo "HEALTHY" || echo "UNHEALTHY")"
  },
  "failed_checks": [
$(IFS=','; printf '"%s"' "${FAILED_CHECKS[*]}" | sed 's/","/", "/g')
  ],
  "detailed_results": [
EOF

    local first=true
    for check_result in "${HEALTH_CHECKS[@]}"; do
        IFS=':' read -r check_name status details <<< "$check_result"
        if [ "$first" = true ]; then
            first=false
        else
            echo "," >> "$output_file"
        fi
        cat >> "$output_file" << EOF
    {
      "check_name": "$check_name",
      "status": "$status",
      "details": "$details"
    }EOF
    done

    cat >> "$output_file" << EOF

  ]
}
EOF

    log_info "JSON report exported to: $output_file"
}

# Main execution
main() {
    # Parse command line arguments
    while [[ $# -gt 0 ]]; do
        case $1 in
            --url)
                BASE_URL="$2"
                shift 2
                ;;
            --namespace)
                NAMESPACE="$2"
                shift 2
                ;;
            --timeout)
                TIMEOUT="$2"
                shift 2
                ;;
            --verbose)
                VERBOSE=true
                shift
                ;;
            --json)
                JSON_OUTPUT="$2"
                shift 2
                ;;
            --help)
                echo "Laravel 2FA Enterprise Health Check Script"
                echo ""
                echo "Usage: $0 [OPTIONS]"
                echo ""
                echo "Options:"
                echo "  --url URL          Target URL for health checks (default: https://2fa.yourdomain.com)"
                echo "  --namespace NS     Kubernetes namespace (default: laravel-2fa)"
                echo "  --timeout SEC      HTTP request timeout in seconds (default: 30)"
                echo "  --verbose          Enable verbose output"
                echo "  --json FILE        Export results to JSON file"
                echo "  --help             Show this help message"
                echo ""
                echo "Environment Variables:"
                echo "  BASE_URL           Override default target URL"
                echo "  NAMESPACE          Override default Kubernetes namespace"
                echo "  TIMEOUT            Override default timeout"
                echo "  VERBOSE            Enable verbose mode (true/false)"
                echo "  SMTP_HOST          SMTP server for connectivity check"
                echo "  SMTP_PORT          SMTP server port"
                exit 0
                ;;
            *)
                log_error "Unknown option: $1"
                echo "Use --help for usage information"
                exit 1
                ;;
        esac
    done

    # Run health checks
    run_health_checks

    # Generate report
    generate_report

    # Export JSON if requested
    if [ -n "${JSON_OUTPUT:-}" ]; then
        export_json_report "$JSON_OUTPUT"
    fi

    # Exit with appropriate code
    if [ ${#FAILED_CHECKS[@]} -eq 0 ]; then
        exit 0
    else
        exit 1
    fi
}

# Execute main function if script is run directly
if [[ "${BASH_SOURCE[0]}" == "${0}" ]]; then
    main "$@"
fi