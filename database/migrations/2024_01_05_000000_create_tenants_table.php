<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Create Tenants Table Migration
 *
 * Creates the master table for tenant management in multi-tenant SaaS architecture.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('domain')->nullable()->unique();
            $table->string('subdomain')->nullable()->unique();
            $table->string('database_name')->unique();
            $table->enum('status', ['active', 'suspended', 'provisioning', 'deprovisioning', 'maintenance'])
                  ->default('active');

            // Configuration and limits
            $table->json('settings')->nullable();
            $table->json('limits')->nullable();
            $table->json('features')->nullable();

            // Billing information
            $table->string('billing_plan')->default('basic');
            $table->json('billing_config')->nullable();

            // Timestamps
            $table->timestamp('provisioned_at')->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            // Indexes
            $table->index(['status']);
            $table->index(['billing_plan']);
            $table->index(['created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tenants');
    }
};