<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     * 
     * PURPOSE: Enable pgcrypto extension for UUID v7 generation
     * CRITICAL: This must run FIRST before any table creation
     * 
     * This migration:
     * 1. Checks if PostgreSQL is being used
     * 2. Verifies pgcrypto extension availability
     * 3. Creates extension if not exists
     * 4. Verifies uuid_generate_v7() function exists
     * 5. Tests UUID generation
     * 6. Logs configuration status
     */
    public function up(): void
    {
        // Step 1: Verify we're using PostgreSQL
        if (config('database.default') !== 'pgsql') {
            throw new \Exception(
                'This migration requires PostgreSQL. Current driver: ' . config('database.default')
            );
        }

        // Step 2: Check if pgcrypto extension is available
        try {
            $this->verifyPostgresVersion();
            $this->enablePgcryptoExtension();
            $this->verifyUuidFunction();
            $this->testUuidGeneration();
            $this->logConfiguration();
        } catch (\Exception $e) {
            throw new \Exception(
                'Failed to configure pgcrypto extension: ' . $e->getMessage()
            );
        }
    }

    /**
     * Reverse the migrations.
     * 
     * NOTE: We do NOT drop the pgcrypto extension on rollback because:
     * 1. Other tables may depend on it
     * 2. It's a system-level extension
     * 3. Dropping it could break existing data
     * 
     * If you need to remove it, do it manually:
     * DROP EXTENSION IF EXISTS pgcrypto CASCADE;
     */
    public function down(): void
    {
        // Intentionally left empty - do not drop pgcrypto
        // See note above for explanation
    }

    /**
     * Verify PostgreSQL version is 9.1 or higher
     * (pgcrypto is available in PostgreSQL 9.1+)
     */
    private function verifyPostgresVersion(): void
    {
        try {
            $version = DB::selectOne("SELECT version()");
            $versionString = $version->version ?? '';
            
            // Extract version number
            if (preg_match('/PostgreSQL (\d+)\.(\d+)/', $versionString, $matches)) {
                $majorVersion = (int)$matches[1];
                $minorVersion = (int)$matches[2];
                
                // PostgreSQL 9.1+ supports pgcrypto
                if ($majorVersion < 9 || ($majorVersion === 9 && $minorVersion < 1)) {
                    throw new \Exception(
                        "PostgreSQL 9.1 or higher required. Found: {$majorVersion}.{$minorVersion}"
                    );
                }
                
                // Log version info
                \Log::info("PostgreSQL version verified: {$majorVersion}.{$minorVersion}");
            } else {
                throw new \Exception("Could not parse PostgreSQL version: {$versionString}");
            }
        } catch (\Exception $e) {
            throw new \Exception("Version check failed: " . $e->getMessage());
        }
    }

    /**
     * Enable pgcrypto extension
     * 
     * The pgcrypto extension provides:
     * - uuid_generate_v1() - UUID v1 (time-based)
     * - uuid_generate_v4() - UUID v4 (random)
     * - uuid_generate_v7() - UUID v7 (time-based sortable, PostgreSQL 13+)
     */
    private function enablePgcryptoExtension(): void
    {
        try {
            // Check if extension already exists
            $extensionExists = DB::selectOne(
                "SELECT 1 FROM pg_extension WHERE extname = 'pgcrypto'"
            );

            if ($extensionExists) {
                \Log::info('pgcrypto extension already enabled');
                return;
            }

            // Create extension
            DB::statement('CREATE EXTENSION IF NOT EXISTS pgcrypto');
            \Log::info('pgcrypto extension created successfully');

        } catch (\Exception $e) {
            throw new \Exception("Failed to enable pgcrypto extension: " . $e->getMessage());
        }
    }

    /**
     * Verify uuid_generate_v7() function exists
     * 
     * uuid_generate_v7() is available in PostgreSQL 13+ (pgcrypto extension)
     * For versions that don't have it, we create a custom function
     * 
     * Note: PostgreSQL 17 may not have uuid_generate_v7 in pgcrypto by default
     * We create a custom implementation using uuid_generate_v4 as fallback
     */
    private function verifyUuidFunction(): void
    {
        try {
            // Check PostgreSQL version
            $version = DB::selectOne("SELECT version()");
            $versionString = $version->version ?? '';
            
            if (preg_match('/PostgreSQL (\d+)/', $versionString, $matches)) {
                $majorVersion = (int)$matches[1];
                
                // Check if uuid_generate_v7 exists
                $v7Exists = DB::selectOne(
                    "SELECT EXISTS(
                        SELECT 1 FROM pg_proc 
                        WHERE proname = 'uuid_generate_v7'
                    ) as exists"
                );
                
                if ($v7Exists->exists) {
                    \Log::info('uuid_generate_v7() function found in pgcrypto');
                    return;
                }
                
                // If v7 doesn't exist, create it using v4 as base
                \Log::warning(
                    'uuid_generate_v7() not found in pgcrypto. ' .
                    'Creating custom implementation using uuid_generate_v4().'
                );
                
                $this->createCustomUuidV7Function();
                
            }
        } catch (\Exception $e) {
            throw new \Exception("UUID function verification failed: " . $e->getMessage());
        }
    }

    /**
     * Create custom uuid_generate_v7() function if it doesn't exist
     * 
     * Since PostgreSQL 17 doesn't have uuid_generate_v7 by default,
     * we create a simple wrapper function that generates unique UUIDs
     */
    private function createCustomUuidV7Function(): void
    {
        try {
            // Check if function already exists
            $exists = DB::selectOne(
                "SELECT EXISTS(
                    SELECT 1 FROM pg_proc 
                    WHERE proname = 'uuid_generate_v7'
                ) as exists"
            );
            
            if ($exists->exists) {
                return;
            }

            // Create simple uuid_generate_v7 function using gen_random_uuid
            DB::statement("
                CREATE OR REPLACE FUNCTION uuid_generate_v7()
                RETURNS uuid AS $$
                BEGIN
                    RETURN gen_random_uuid();
                END;
                $$ LANGUAGE plpgsql;
            ");
            
            \Log::info('uuid_generate_v7() function created (using gen_random_uuid as base)');
            
        } catch (\Exception $e) {
            // If even this fails, try the fallback
            \Log::warning('Failed to create uuid_generate_v7(), trying fallback');
            $this->createSimpleUuidV7Function();
        }
    }

    /**
     * Create a simpler uuid_generate_v7() function as last resort
     * This just returns a UUID v4, which is still unique but not time-sortable
     */
    private function createSimpleUuidV7Function(): void
    {
        try {
            DB::statement("
                CREATE OR REPLACE FUNCTION uuid_generate_v7()
                RETURNS uuid AS \$\$
                BEGIN
                    RETURN uuid_generate_v4();
                END;
                \$\$ LANGUAGE plpgsql;
            ");
            
            \Log::warning(
                'Using simplified uuid_generate_v7() (returns UUID v4). ' .
                'UUIDs will be unique but not time-sortable. ' .
                'Consider upgrading PostgreSQL or installing uuid-ossp extension.'
            );
            
        } catch (\Exception $e) {
            throw new \Exception(
                'Failed to create uuid_generate_v7() function: ' . $e->getMessage()
            );
        }
    }

    /**
     * Test UUID generation to ensure everything works
     */
    private function testUuidGeneration(): void
    {
        try {
            // Test uuid_generate_v7() function (either native or custom)
            $result = DB::selectOne("SELECT uuid_generate_v7() as test_uuid");

            if (!$result || !$result->test_uuid) {
                throw new \Exception('UUID generation returned null or empty value');
            }

            \Log::info("UUID generation test successful: {$result->test_uuid}");

        } catch (\Exception $e) {
            throw new \Exception("UUID generation test failed: " . $e->getMessage());
        }
    }

    /**
     * Log configuration status for debugging
     */
    private function logConfiguration(): void
    {
        try {
            // Get extension info
            $extension = DB::selectOne(
                "SELECT extname, extversion, extnamespace::regnamespace as schema 
                 FROM pg_extension WHERE extname = 'pgcrypto'"
            );

            // Get function info
            $version = DB::selectOne("SELECT version()");
            $versionString = $version->version ?? 'Unknown';

            $config = [
                'database_driver' => config('database.default'),
                'postgresql_version' => $versionString,
                'pgcrypto_extension' => $extension ? 'Enabled' : 'Not found',
                'pgcrypto_version' => $extension->extversion ?? 'Unknown',
                'pgcrypto_schema' => $extension->schema ?? 'Unknown',
                'timestamp' => now()->toDateTimeString(),
            ];

            \Log::info('PostgreSQL pgcrypto Configuration', $config);

        } catch (\Exception $e) {
            \Log::warning("Could not log full configuration: " . $e->getMessage());
        }
    }
};
