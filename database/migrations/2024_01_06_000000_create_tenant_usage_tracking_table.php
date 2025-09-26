<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Create Tenant Usage Tracking Table Migration
 *
 * Tracks resource usage and billing metrics for tenants.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('tenant_usage_tracking', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->onDelete('cascade');
            $table->string('resource_type'); // api_requests, sms_sent, storage_used, etc.
            $table->bigInteger('usage_count')->default(0);
            $table->decimal('cost_amount', 10, 4)->default(0.0000);
            $table->string('currency', 3)->default('USD');
            $table->date('usage_date');
            $table->json('metadata')->nullable(); // Additional tracking data
            $table->timestamps();

            // Indexes
            $table->unique(['tenant_id', 'resource_type', 'usage_date']);
            $table->index(['tenant_id', 'usage_date']);
            $table->index(['resource_type', 'usage_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tenant_usage_tracking');
    }
};