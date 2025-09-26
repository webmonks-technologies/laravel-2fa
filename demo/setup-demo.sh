#!/bin/bash

# Laravel 2FA v1.2 Enterprise Demo - Setup Script
# This script sets up the complete enterprise sales demo environment

set -e

echo "🚀 Laravel 2FA v1.2 Enterprise Demo Setup"
echo "========================================="

# Color codes
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
NC='\033[0m' # No Color

# Function to print colored output
print_status() {
    echo -e "${GREEN}✓${NC} $1"
}

print_warning() {
    echo -e "${YELLOW}⚠${NC} $1"
}

print_error() {
    echo -e "${RED}✗${NC} $1"
}

print_info() {
    echo -e "${BLUE}ℹ${NC} $1"
}

# Check if we're in the correct directory
if [ ! -f "composer.json" ]; then
    print_error "Please run this script from the demo/app directory"
    exit 1
fi

print_info "Setting up Laravel 2FA Enterprise Demo Environment..."
echo ""

# Step 1: Install PHP dependencies
print_info "Step 1: Installing PHP dependencies..."
if command -v composer &> /dev/null; then
    composer install --optimize-autoloader
    print_status "PHP dependencies installed"
else
    print_error "Composer not found. Please install Composer first."
    exit 1
fi

# Step 2: Set up environment file
print_info "Step 2: Setting up environment configuration..."
if [ ! -f ".env" ]; then
    cp .env.example .env
    print_status "Environment file created"
else
    print_warning "Environment file already exists"
fi

# Generate application key
php artisan key:generate --ansi
print_status "Application key generated"

# Step 3: Set up database
print_info "Step 3: Setting up database..."

# Create SQLite database if it doesn't exist
if [ ! -f "database/demo.sqlite" ]; then
    mkdir -p database
    touch database/demo.sqlite
    print_status "SQLite database file created"
fi

# Run migrations
php artisan migrate --force
print_status "Database migrations completed"

# Step 4: Seed demo data
print_info "Step 4: Seeding enterprise demo data..."
php artisan db:seed --class=EnterpriseDemoSeeder --force
print_status "Demo data seeded successfully"

# Step 5: Set up storage links
print_info "Step 5: Setting up storage..."
php artisan storage:link
print_status "Storage symlink created"

# Step 6: Clear and optimize caches
print_info "Step 6: Optimizing application..."
php artisan config:clear
php artisan route:clear
php artisan view:clear
php artisan config:cache
php artisan route:cache
print_status "Application optimized"

# Step 7: Set permissions (for Linux/Mac)
if [[ "$OSTYPE" != "msys" && "$OSTYPE" != "win32" ]]; then
    print_info "Step 7: Setting file permissions..."
    chmod -R 775 storage bootstrap/cache
    print_status "File permissions set"
fi

echo ""
print_status "🎉 Laravel 2FA Enterprise Demo setup completed!"
echo ""

# Display access information
echo "📋 Demo Access Information:"
echo "═══════════════════════════"
echo ""
echo "🌐 Demo URLs:"
echo "   • Main Demo:           http://localhost:8000"
echo "   • Admin Dashboard:     http://localhost:8000/admin"
echo "   • Sales Presentations: http://localhost:8000/sales"
echo "   • Mobile Demo:         http://localhost:8000/mobile"
echo ""

echo "🚀 Quick Start Commands:"
echo "   • Start server:        php artisan serve --port=8000"
echo "   • View routes:         php artisan route:list"
echo "   • Clear cache:         php artisan cache:clear"
echo "   • Reset demo data:     php artisan migrate:refresh --seed"
echo ""

echo "📊 Demo Features Available:"
echo "   ✓ WebAuthn/FIDO2 Hardware Key Demo"
echo "   ✓ Biometric Authentication (TouchID/FaceID)"
echo "   ✓ Multi-Tenant Enterprise Administration"
echo "   ✓ Real-Time Security Analytics"
echo "   ✓ Performance Benchmarking"
echo "   ✓ Compliance Reporting (SOC 2, HIPAA, GDPR)"
echo "   ✓ Mobile Cross-Platform Demonstrations"
echo "   ✓ ROI Calculator and Sales Materials"
echo ""

echo "🔐 Enterprise Demo Credentials:"
echo "   • Admin User:     admin@acme.demo.local"
echo "   • Security User:  security@acme.demo.local"
echo "   • Demo Password:  demo123 (for testing only)"
echo ""

echo "💡 Pro Tips:"
echo "   • Use Chrome/Safari for best WebAuthn demo experience"
echo "   • Hardware security keys work with the live demos"
echo "   • All data is simulated for demonstration purposes"
echo "   • Mobile demos work best on actual mobile devices"
echo ""

# Start the server automatically if requested
read -p "🚀 Would you like to start the demo server now? (y/N): " -n 1 -r
echo ""
if [[ $REPLY =~ ^[Yy]$ ]]; then
    print_info "Starting Laravel 2FA Enterprise Demo server..."
    echo ""
    print_status "Demo server starting at http://localhost:8000"
    print_info "Press Ctrl+C to stop the server"
    echo ""
    php artisan serve --port=8000
else
    echo ""
    print_info "To start the demo server manually, run:"
    echo "   php artisan serve --port=8000"
    echo ""
fi

echo "📞 Enterprise Sales Contact:"
echo "   Email: enterprise@webmonks.in"
echo "   Demo Support: Available 24/7"
echo ""
echo "Happy demoing! 🎯"