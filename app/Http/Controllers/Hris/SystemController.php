<?php

namespace App\Http\Controllers\Hris;

use App\Services\Hris\AccessService;
use App\Services\Hris\AuditService;
use App\Services\Hris\BackupService;
use App\Services\Hris\HrisTime;
use App\Services\Hris\SessionService;
use Illuminate\Http\Request;

/**
 * Backup & Environment (Administrator only): what this installation is, and a copy of the whole database.
 * A backup is a database dump in the backup folder of the server (HRIS_BACKUP_DIR). Salary amounts stay encrypted in it,
 * so the backup is only usable together with the salary key of this installation.
 */
class SystemController extends HrisController
{
    public function __construct(SessionService $sessions, AuditService $audit, AccessService $access, private BackupService $backupService)
    {
        parent::__construct($sessions, $audit, $access);
    }

    public function info()
    {
        $db = $this->db();
        $count = fn (string $t, ?\Closure $w = null) => (int) ($w ? $w($db->table($t)) : $db->table($t))->count();

        return $this->ok([
            'environment' => app()->environment(),
            'database' => $db->getDatabaseName(),
            'php' => PHP_VERSION,
            'laravel' => app()->version(),
            'time' => HrisTime::now(),
            'counts' => [
                'employees' => $count('employees'),
                'active_employees' => $count('employees', fn ($q) => $q->where('employment_status', 'Active')),
                'masters' => $count('master_records'),
                'transactions' => $count('transactions'),
                'users' => $count('users'),
                'payroll_runs' => $count('payroll_runs'),
            ],
            'last_payroll' => $db->table('payroll_runs')->where('type', 'Salary')->orderByDesc('period')->value('period'),
            // on IT's server IT makes the backups; the page shows only when the last one was made (the user, 04-12-2026)
            'can_backup' => $this->appBackup(),
            'backups' => $this->appBackup() ? $this->backups() : [],
            'last_backup' => $this->lastBackup(),
        ]);
    }

    public function backup(Request $request)
    {
        $this->needAppBackup();
        $me = $this->user($request);
        try {
            $name = $this->backupService->make();
        } catch (\RuntimeException $e) {
            throw $e->getMessage() === 'BACKUP_FOLDER' ? new HrisStop(500, 'BACKUP_FOLDER', 'The backup folder cannot be made on the server.')
                : new HrisStop(500, 'BACKUP_FAILED', 'The backup could not be made. Ask IT to check the database dump tool (HRIS_DUMP_BIN).');
        }
        $this->atomic(fn () => $this->audit->add(['action' => 'Backup', 'route' => '/uat_data', 'record' => $name, 'detail' => 'Database backup made on the server'], $me));

        return $this->ok(['file' => $name, 'backups' => $this->backups()]);
    }

    public function download(Request $request, string $name)
    {
        $this->needAppBackup();
        if (! preg_match('/^hris_backup_\d{8}_\d{6}\.sql$/', $name) || ! is_file($path = $this->dir().DIRECTORY_SEPARATOR.$name)) {
            throw new HrisStop(404, 'NOT_FOUND', 'This backup is not found.');
        }
        $me = $this->user($request);
        $this->atomic(fn () => $this->audit->add(['action' => 'Download', 'route' => '/uat_data', 'record' => $name, 'detail' => 'Database backup downloaded'], $me));

        return response()->download($path, $name, ['Content-Type' => 'application/sql']);
    }

    private function backups(): array
    {
        $out = [];
        foreach (glob($this->dir().DIRECTORY_SEPARATOR.'hris_backup_*.sql') ?: [] as $f) {
            $out[] = ['file' => basename($f), 'size' => filesize($f), 'at' => date('Y-m-d H:i:s', filemtime($f))];
        }
        usort($out, fn ($a, $b) => strcmp($b['file'], $a['file']));

        return array_slice($out, 0, 30);
    }

    /** Only the local UAT installation makes and downloads backups in the program; on a server IT does it. */
    private function appBackup(): bool
    {
        return config('hris.local_only') === true;
    }

    private function needAppBackup(): void
    {
        if (! $this->appBackup()) {
            throw new HrisStop(403, 'IT_BACKUP', 'Backups are made by IT on the server. This page only shows when the last one was made.');
        }
    }

    /** The time of the newest backup in the backup folder, also one that IT made (sql, gz, zip or 7z). */
    private function lastBackup(): ?string
    {
        $t = 0;
        foreach (['sql', 'gz', 'zip', '7z'] as $ext) {
            foreach (glob($this->dir().DIRECTORY_SEPARATOR.'*.'.$ext) ?: [] as $f) {
                $t = max($t, (int) filemtime($f));
            }
        }

        return $t ? date('Y-m-d H:i:s', $t) : null;
    }

    private function dir(): string
    {
        return $this->backupService->dir();
    }
}
