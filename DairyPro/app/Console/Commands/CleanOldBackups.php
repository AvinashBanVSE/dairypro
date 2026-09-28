<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use App\Helpers\DateHelper;
use Carbon\Carbon;

class CleanOldBackups extends Command
{
    protected $signature = 'backup:clean';
    protected $description = 'Delete backups older than 90 days (keeps minimum 5 most recent)';

    public function handle(): int
    {
        $this->info('Starting backup cleanup...');

        try {
            $backupPath = storage_path('app/backups');

            if (!file_exists($backupPath)) {
                $this->info('No backups directory found');
                return Command::SUCCESS;
            }

            // Get retention days from system settings
            $retentionDays = DB::table('system_settings')
                ->where('setting_key', 'backup_retention_days')
                ->value('setting_value') ?? 90;

            $cutoffDate = DateHelper::now()->subDays($retentionDays);

            // Get all backup files
            $files = glob("{$backupPath}/backup_*.sql.gz.enc");
            
            if (empty($files)) {
                $this->info('No backup files found');
                return Command::SUCCESS;
            }

            // Sort by modification time (newest first)
            usort($files, function($a, $b) {
                return filemtime($b) - filemtime($a);
            });

            $deletedCount = 0;
            $keptCount = 0;

            foreach ($files as $index => $file) {
                $fileTime = Carbon::createFromTimestamp(filemtime($file));
                
                // Always keep the 5 most recent backups
                if ($index < 5) {
                    $keptCount++;
                    continue;
                }

                // Delete if older than retention period
                if ($fileTime->lt($cutoffDate)) {
                    unlink($file);
                    $deletedCount++;
                    $this->info("Deleted: " . basename($file));
                } else {
                    $keptCount++;
                }
            }

            $this->info("Cleanup complete:");
            $this->info("- Deleted: {$deletedCount} old backups");
            $this->info("- Kept: {$keptCount} recent backups");

            // Log the cleanup
            DB::table('system_logs')->insert([
                'id' => DB::raw('uuid_generate_v7()'),
                'action' => 'backup_cleanup',
                'entity_type' => 'System',
                'severity' => 'info',
                'message' => "Backup cleanup: deleted {$deletedCount}, kept {$keptCount}",
                'created_at' => now(),
            ]);

            return Command::SUCCESS;

        } catch (\Exception $e) {
            $this->error('Backup cleanup failed: ' . $e->getMessage());
            
            // Log the failure
            DB::table('system_logs')->insert([
                'id' => DB::raw('uuid_generate_v7()'),
                'action' => 'backup_cleanup_failed',
                'entity_type' => 'System',
                'severity' => 'error',
                'message' => 'Backup cleanup failed: ' . $e->getMessage(),
                'created_at' => now(),
            ]);

            return Command::FAILURE;
        }
    }
}
