<?php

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
        Schema::create('sso_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('provider', 50)->index();
            $table->string('external_id', 255)->index();
            $table->string('session_id', 255)->nullable()->index();
            $table->json('attributes')->nullable();
            $table->timestamp('valid_until')->nullable()->index();
            $table->json('metadata')->nullable();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable()->index();
            $table->text('user_agent')->nullable();
            $table->timestamp('last_used_at')->nullable()->index();
            $table->timestamps();

            // Indexes for performance
            $table->index(['provider', 'external_id']);
            $table->index(['user_id', 'provider']);
            $table->index(['valid_until', 'provider']);
            $table->index(['created_at', 'provider']);

            // Foreign key constraint (optional, depends on your user model)
            $table->foreign('user_id')
                  ->references('id')
                  ->on('users')
                  ->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sso_sessions');
    }
};