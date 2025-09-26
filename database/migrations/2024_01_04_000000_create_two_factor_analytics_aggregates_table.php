<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('two_factor_analytics_aggregates', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable()->index();
            $table->string('period_type')->index(); // 'hour', 'day', 'week', 'month'
            $table->date('period_date')->index();
            $table->time('period_hour')->nullable()->index();
            $table->string('dimension_type')->index(); // 'method', 'provider', 'country', 'device', 'overall'
            $table->string('dimension_value')->nullable()->index();

            // Metrics
            $table->bigInteger('total_events')->default(0);
            $table->bigInteger('success_count')->default(0);
            $table->bigInteger('failure_count')->default(0);
            $table->decimal('success_rate', 5, 2)->default(0); // Percentage
            $table->bigInteger('unique_users')->default(0);
            $table->bigInteger('new_users')->default(0);
            $table->decimal('avg_duration_ms', 8, 2)->default(0);
            $table->decimal('p95_duration_ms', 8, 2)->default(0);
            $table->integer('security_incidents')->default(0);
            $table->decimal('avg_risk_score', 3, 2)->default(0);

            // Method-specific metrics
            $table->bigInteger('email_otp_count')->default(0);
            $table->bigInteger('sms_otp_count')->default(0);
            $table->bigInteger('totp_count')->default(0);
            $table->bigInteger('webauthn_count')->default(0);
            $table->bigInteger('recovery_code_count')->default(0);

            // Geographic metrics (when dimension_type = 'country')
            $table->string('country_code', 2)->nullable()->index();
            $table->string('country_name')->nullable();

            // Device metrics (when dimension_type = 'device')
            $table->string('device_type')->nullable()->index();
            $table->string('browser')->nullable();
            $table->string('os')->nullable();

            $table->timestamp('last_updated_at');
            $table->timestamps();

            // Unique constraint for aggregation periods
            $table->unique([
                'tenant_id', 'period_type', 'period_date', 'period_hour',
                'dimension_type', 'dimension_value'
            ], 'analytics_aggregates_unique');

            // Indexes for dashboard queries
            $table->index(['period_type', 'period_date']);
            $table->index(['tenant_id', 'period_type', 'period_date']);
            $table->index(['dimension_type', 'period_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('two_factor_analytics_aggregates');
    }
};