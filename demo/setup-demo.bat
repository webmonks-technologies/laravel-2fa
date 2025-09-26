@echo off
setlocal enabledelayedexpansion

REM Laravel 2FA v1.2 Enterprise Demo - Windows Setup Script
REM This script sets up the complete enterprise sales demo environment

echo.
echo 🚀 Laravel 2FA v1.2 Enterprise Demo Setup
echo =========================================
echo.

REM Check if we're in the correct directory
if not exist "composer.json" (
    echo ❌ Error: Please run this script from the demo\app directory
    pause
    exit /b 1
)

echo ℹ️ Setting up Laravel 2FA Enterprise Demo Environment...
echo.

REM Step 1: Install PHP dependencies
echo ℹ️ Step 1: Installing PHP dependencies...
where composer >nul 2>nul
if %ERRORLEVEL% neq 0 (
    echo ❌ Error: Composer not found. Please install Composer first.
    pause
    exit /b 1
)

composer install --optimize-autoloader
if %ERRORLEVEL% equ 0 (
    echo ✅ PHP dependencies installed
) else (
    echo ❌ Error installing PHP dependencies
    pause
    exit /b 1
)

REM Step 2: Set up environment file
echo ℹ️ Step 2: Setting up environment configuration...
if not exist ".env" (
    copy .env.example .env >nul
    echo ✅ Environment file created
) else (
    echo ⚠️ Environment file already exists
)

REM Generate application key
php artisan key:generate --ansi
echo ✅ Application key generated

REM Step 3: Set up database
echo ℹ️ Step 3: Setting up database...

REM Create SQLite database if it doesn't exist
if not exist "database" mkdir database
if not exist "database\demo.sqlite" (
    echo. > database\demo.sqlite
    echo ✅ SQLite database file created
)

REM Run migrations
php artisan migrate --force
if %ERRORLEVEL% equ 0 (
    echo ✅ Database migrations completed
) else (
    echo ❌ Error running migrations
    pause
    exit /b 1
)

REM Step 4: Seed demo data
echo ℹ️ Step 4: Seeding enterprise demo data...
php artisan db:seed --class=EnterpriseDemoSeeder --force
if %ERRORLEVEL% equ 0 (
    echo ✅ Demo data seeded successfully
) else (
    echo ❌ Error seeding demo data
    pause
    exit /b 1
)

REM Step 5: Set up storage links
echo ℹ️ Step 5: Setting up storage...
php artisan storage:link
echo ✅ Storage symlink created

REM Step 6: Clear and optimize caches
echo ℹ️ Step 6: Optimizing application...
php artisan config:clear
php artisan route:clear
php artisan view:clear
php artisan config:cache
php artisan route:cache
echo ✅ Application optimized

echo.
echo ✅ 🎉 Laravel 2FA Enterprise Demo setup completed!
echo.

REM Display access information
echo 📋 Demo Access Information:
echo ═══════════════════════════
echo.
echo 🌐 Demo URLs:
echo    • Main Demo:           http://localhost:8000
echo    • Admin Dashboard:     http://localhost:8000/admin
echo    • Sales Presentations: http://localhost:8000/sales
echo    • Mobile Demo:         http://localhost:8000/mobile
echo.

echo 🚀 Quick Start Commands:
echo    • Start server:        php artisan serve --port=8000
echo    • View routes:         php artisan route:list
echo    • Clear cache:         php artisan cache:clear
echo    • Reset demo data:     php artisan migrate:refresh --seed
echo.

echo 📊 Demo Features Available:
echo    ✅ WebAuthn/FIDO2 Hardware Key Demo
echo    ✅ Biometric Authentication (TouchID/FaceID)
echo    ✅ Multi-Tenant Enterprise Administration
echo    ✅ Real-Time Security Analytics
echo    ✅ Performance Benchmarking
echo    ✅ Compliance Reporting (SOC 2, HIPAA, GDPR)
echo    ✅ Mobile Cross-Platform Demonstrations
echo    ✅ ROI Calculator and Sales Materials
echo.

echo 🔐 Enterprise Demo Credentials:
echo    • Admin User:     admin@acme.demo.local
echo    • Security User:  security@acme.demo.local
echo    • Demo Password:  demo123 (for testing only)
echo.

echo 💡 Pro Tips:
echo    • Use Chrome/Safari for best WebAuthn demo experience
echo    • Hardware security keys work with the live demos
echo    • All data is simulated for demonstration purposes
echo    • Mobile demos work best on actual mobile devices
echo.

REM Ask if user wants to start the server
set /p start_server="🚀 Would you like to start the demo server now? (y/N): "
if /i "%start_server%"=="y" (
    echo.
    echo ℹ️ Starting Laravel 2FA Enterprise Demo server...
    echo.
    echo ✅ Demo server starting at http://localhost:8000
    echo ℹ️ Press Ctrl+C to stop the server
    echo.
    php artisan serve --port=8000
) else (
    echo.
    echo ℹ️ To start the demo server manually, run:
    echo    php artisan serve --port=8000
    echo.
)

echo 📞 Enterprise Sales Contact:
echo    Email: enterprise@webmonks.in
echo    Demo Support: Available 24/7
echo.
echo Happy demoing! 🎯
echo.
pause