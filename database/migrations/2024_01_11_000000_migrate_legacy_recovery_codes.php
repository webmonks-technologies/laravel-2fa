<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

return new class extends Migration
{
    /**
     * Run the migrations
     *
     * Migrate legacy recovery codes to new encrypted format for v1.2
     */
    public function up(): void
    {
        // Create temporary table for migration tracking
        Schema::create('recovery_code_migration_log', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('tenant_id')->nullable();
            $table->integer('codes_migrated')->default(0);
            $table->boolean('migration_successful')->default(false);
            $table->text('migration_notes')->nullable();
            $table->timestamp('migrated_at');

            $table->index(['user_id', 'tenant_id']);
        });

        // Batch process recovery codes migration
        $this->migrateRecoveryCodes();

        // Update recovery codes structure in two_factor_auth table
        $this->updateRecoveryCodesStructure();

        // Clean up temporary table after successful migration
        Schema::dropIfExists('recovery_code_migration_log');
    }

    /**
     * Reverse the migrations
     */
    public function down(): void
    {
        // Revert recovery codes to legacy format
        DB::table('two_factor_auth')
            ->whereNotNull('recovery_codes')
            ->chunkById(100, function ($records) {
                foreach ($records as $record) {
                    $recoveryCodes = json_decode($record->recovery_codes, true);

                    if (is_array($recoveryCodes) && isset($recoveryCodes['codes'])) {
                        // Revert to simple array format (less secure)
                        $legacyCodes = array_map(function ($code) {
                            return $code['code'] ?? $code;
                        }, $recoveryCodes['codes']);

                        DB::table('two_factor_auth')
                            ->where('id', $record->id)
                            ->update([
                                'recovery_codes' => json_encode($legacyCodes),
                                'updated_at' => now(),
                            ]);
                    }
                }
            });
    }

    /**
     * Migrate legacy recovery codes to new encrypted format
     */
    private function migrateRecoveryCodes(): void
    {
        $totalRecords = DB::table('two_factor_auth')
            ->whereNotNull('recovery_codes')
            ->count();

        echo "Migrating {$totalRecords} recovery code records...\n";

        $migrated = 0;
        $failed = 0;

        DB::table('two_factor_auth')
            ->whereNotNull('recovery_codes')
            ->chunkById(100, function ($records) use (&$migrated, &$failed) {
                foreach ($records as $record) {
                    try {
                        $this->migrateUserRecoveryCodes($record);
                        $migrated++;

                        if ($migrated % 100 === 0) {
                            echo "Migrated {$migrated} records...\n";
                        }
                    } catch (Exception $e) {
                        $failed++;
                        $this->logMigrationFailure($record, $e->getMessage());
                        echo "Failed to migrate user {$record->user_id}: {$e->getMessage()}\n";
                    }
                }
            });

        echo "Migration completed: {$migrated} successful, {$failed} failed\n";
    }

    /**
     * Migrate recovery codes for a single user
     */
    private function migrateUserRecoveryCodes($record): void
    {
        $recoveryCodes = json_decode($record->recovery_codes, true);

        // Skip if already migrated to new format
        if (is_array($recoveryCodes) && isset($recoveryCodes['version']) && $recoveryCodes['version'] === '1.2') {
            return;
        }

        // Convert legacy format to new structure
        $newRecoveryCodes = $this->convertToNewFormat($recoveryCodes);

        // Update the record
        DB::table('two_factor_auth')
            ->where('id', $record->id)
            ->update([
                'recovery_codes' => json_encode($newRecoveryCodes),
                'updated_at' => now(),
            ]);

        // Log successful migration
        DB::table('recovery_code_migration_log')->insert([
            'user_id' => $record->user_id,
            'tenant_id' => $record->tenant_id,
            'codes_migrated' => count($newRecoveryCodes['codes']),
            'migration_successful' => true,
            'migration_notes' => 'Successfully migrated to v1.2 format',
            'migrated_at' => now(),
        ]);
    }

    /**
     * Convert legacy recovery codes to new secure format
     */
    private function convertToNewFormat($legacyCodes): array
    {
        if (!is_array($legacyCodes)) {
            $legacyCodes = json_decode($legacyCodes, true) ?: [];
        }

        $newFormat = [
            'version' => '1.2',
            'encryption' => 'AES-256-GCM',
            'created_at' => now()->toISOString(),
            'codes' => [],
            'metadata' => [
                'total_generated' => count($legacyCodes),
                'total_used' => 0,
                'last_used_at' => null,
                'generation_method' => 'migration_from_v1.1',
            ]
        ];

        foreach ($legacyCodes as $index => $code) {
            // Handle both string codes and object codes
            if (is_string($code)) {
                $newFormat['codes'][] = [
                    'id' => $this->generateCodeId(),
                    'code' => $this->encryptRecoveryCode($code),
                    'hash' => Hash::make($code),
                    'used' => false,
                    'used_at' => null,
                    'used_ip' => null,
                    'created_at' => now()->toISOString(),
                ];
            } elseif (is_array($code) && isset($code['code'])) {
                $newFormat['codes'][] = [
                    'id' => $this->generateCodeId(),
                    'code' => $this->encryptRecoveryCode($code['code']),
                    'hash' => Hash::make($code['code']),
                    'used' => $code['used'] ?? false,
                    'used_at' => $code['used_at'] ?? null,
                    'used_ip' => $code['used_ip'] ?? null,
                    'created_at' => $code['created_at'] ?? now()->toISOString(),
                ];

                if (!empty($code['used'])) {
                    $newFormat['metadata']['total_used']++;
                    if (empty($newFormat['metadata']['last_used_at']) ||
                        $code['used_at'] > $newFormat['metadata']['last_used_at']) {
                        $newFormat['metadata']['last_used_at'] = $code['used_at'];
                    }
                }
            }
        }

        return $newFormat;
    }

    /**
     * Generate unique code ID
     */
    private function generateCodeId(): string
    {
        return 'rc_' . bin2hex(random_bytes(8)) . '_' . time();
    }

    /**
     * Encrypt recovery code using application key
     */
    private function encryptRecoveryCode(string $code): string
    {
        return encrypt($code);
    }

    /**
     * Update recovery codes structure for enhanced security
     */
    private function updateRecoveryCodesStructure(): void
    {
        // Add additional columns for recovery code management
        Schema::table('two_factor_auth', function (Blueprint $table) {
            $table->timestamp('recovery_codes_generated_at')->nullable()->after('recovery_codes')
                ->comment('When recovery codes were last generated');
            $table->unsignedTinyInteger('recovery_codes_remaining')->default(0)->after('recovery_codes_generated_at')
                ->comment('Number of unused recovery codes');
            $table->json('recovery_code_usage_log')->nullable()->after('recovery_codes_remaining')
                ->comment('Log of recovery code usage for audit');
        });

        // Update remaining codes count for migrated records
        DB::table('two_factor_auth')
            ->whereNotNull('recovery_codes')
            ->chunkById(100, function ($records) {
                foreach ($records as $record) {
                    $recoveryCodes = json_decode($record->recovery_codes, true);

                    if (is_array($recoveryCodes) && isset($recoveryCodes['codes'])) {
                        $remainingCount = collect($recoveryCodes['codes'])
                            ->where('used', false)
                            ->count();

                        DB::table('two_factor_auth')
                            ->where('id', $record->id)
                            ->update([
                                'recovery_codes_generated_at' => $recoveryCodes['created_at'] ?? now(),
                                'recovery_codes_remaining' => $remainingCount,
                                'recovery_code_usage_log' => json_encode([
                                    'migrated_at' => now()->toISOString(),
                                    'migration_source' => 'v1.1_upgrade',
                                    'total_migrated' => count($recoveryCodes['codes']),
                                    'remaining_after_migration' => $remainingCount,
                                ]),
                            ]);
                    }
                }
            });
    }

    /**
     * Log migration failure for troubleshooting
     */
    private function logMigrationFailure($record, string $error): void
    {
        DB::table('recovery_code_migration_log')->insert([
            'user_id' => $record->user_id,
            'tenant_id' => $record->tenant_id,
            'codes_migrated' => 0,
            'migration_successful' => false,
            'migration_notes' => "Migration failed: {$error}",
            'migrated_at' => now(),
        ]);
    }
};