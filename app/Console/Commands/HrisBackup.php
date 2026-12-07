<?php

namespace App\Console\Commands;

use App\Services\Hris\BackupService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * The scheduled backup of IT on a server (cron or Task Scheduler), outside the requests of the users:
 * php artisan hris:backup --keep=30
 */
class HrisBackup extends Command
{
    protected $signature = 'hris:backup {--keep=30 : delete HRIS backups older than this many days (0 = keep all)}';

    protected $description = 'Makes a compressed database backup of HRIS in HRIS_BACKUP_DIR and deletes the old ones';

    public function handle(BackupService $backups): int
    {
        try {
            $name = $backups->make(true);
        } catch (\RuntimeException $e) {
            $this->error('The backup could not be made ('.$e->getMessage().'). See the log of Laravel; check HRIS_DUMP_BIN and HRIS_BACKUP_DIR.');

            return self::FAILURE;
        }
        $keep = max(0, (int) $this->option('keep'));
        $old = $keep > 0 ? $backups->prune($keep) : 0;
        Log::info('HRIS backup made', ['file' => $name, 'deleted_old' => $old]);
        $this->info('Backup: '.$backups->dir().DIRECTORY_SEPARATOR.$name.($old ? "; $old old backup(s) deleted" : ''));

        return self::SUCCESS;
    }
}
