<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Create Tenant Billing Events Table Migration
 *
 * Tracks billing events and subscription changes for tenants.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('tenant_billing_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->onDelete('cascade');
            $table->string('event_type'); // subscription_created, upgraded, downgraded, cancelled, payment_failed, etc.
            $table->string('previous_plan')->nullable();
            $table->string('new_plan')->nullable();
            $table->decimal('amount', 10, 2)->nullable();
            $table->string('currency', 3)->default('USD');
            $table->string('external_transaction_id')->nullable(); // Stripe, PayPal, etc.
            $table->json('event_data')->nullable();
            $table->string('processed_by')->nullable(); // user_id or system
            $table->timestamp('processed_at');
            $table->timestamps();

            // Indexes
            $table->index(['tenant_id', 'event_type']);
            $table->index(['event_type', 'processed_at']);
            $table->index(['external_transaction_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tenant_billing_events');
    }
};