<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use App\Helpers\DateHelper;

class CreateBackup extends Command
{
    protected $signature = 'backup:create';
    protected $description = 'Create encrypted database backup';

    public function handle(): int
    {
        $this->info('Starting database backup...');

        try {
            $timestamp = DateHelper::now()->format('Y-m-d_H-i-s');
            $filename = "backup_{$timestamp}.sql";
            $gzFilename = "{$filename}.gz";
            $encryptedFilename = "{$gzFilename}.enc";
            
            $backupPath = storage_path('app/backups');
            
            // Create backups directory if it doesn't exist
            if (!file_exists($backupPath)) {
                mkdir($backupPath, 0755, true);
            }

            $fullPath = "{$backupPath}/{$filename}";
            $gzPath = "{$backupPath}/{$gzFilename}";
            $encPath = "{$backupPath}/{$encryptedFilename}";

            // Get database credentials
            $database = config('database.connections.pgsql.database');
            $username = config('database.connections.pgsql.username');
            $password = config('database.connections.pgsql.password');
            $host = config('database.connections.pgsql.host');
            $port = config('database.connections.pgsql.port');

            // Set PGPASSWORD environment variable
            putenv("PGPASSWORD={$password}");

            // Create PostgreSQL dump
            $command = sprintf(
                'pg_dump -h %s -p %s -U %s -d %s -F p -f %s',
                escapeshellarg($host),
                escapeshellarg($port),
                escapeshellarg($username),
                escapeshellarg($database),
                escapeshellarg($fullPath)
            );

            exec($command, $output, $returnCode);

            if ($returnCode !== 0) {
                $this->error('Database dump failed');
                return Command::FAILURE;
            }

            $this->info('Database dumped successfully');

            // Compress with gzip
            exec("gzip -c {$fullPath} > {$gzPath}", $output, $returnCode);
            
            if ($returnCode !== 0) {
                $this->error('Compression failed');
                return Command::FAILURE;
            }

            $this->info('Backup compressed successfully');

            // Encrypt the backup
            $encryptionKey = config('app.key');
            $data = file_get_contents($gzPath);
            $encrypted = encrypt($data);
            file_put_contents($encPath, $encrypted);

            $this->info('Backup encrypted successfully');

            // Clean up temporary files
            unlink($fullPath);
            unlink($gzPath);

            $size = filesize($encPath);
            $sizeInMB = round($size / 1024 / 1024, 2);

            $this->info("Backup created: {$encryptedFilename} ({$sizeInMB} MB)");
            $this->info("Location: {$backupPath}");

            // Log the backup
            DB::table('system_logs')->insert([
                'id' => DB::raw('uuid_generate_v7()'),
                'action' => 'backup_created',
                'entity_type' => 'System',
                'severity' => 'info',
                'message' => "Backup created: {$encryptedFilename} ({$sizeInMB} MB)",
                'created_at' => now(),
            ]);

            return Command::SUCCESS;

        } catch (\Exception $e) {
            $this->error('Backup failed: ' . $e->getMessage());
            
            // Log the failure
            DB::table('system_logs')->insert([
                'id' => DB::raw('uuid_generate_v7()'),
                'action' => 'backup_failed',
                'entity_type' => 'System',
                'severity' => 'error',
                'message' => 'Backup failed: ' . $e->getMessage(),
                'created_at' => now(),
            ]);

            return Command::FAILURE;
        }
    }
}
