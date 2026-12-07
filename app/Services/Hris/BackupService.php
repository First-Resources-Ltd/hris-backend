<?php

namespace App\Services\Hris;

use Illuminate\Support\Facades\Log;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * A database backup with the dump tool of MariaDB/MySQL into the backup folder (HRIS_BACKUP_DIR). Used by the button of the
 * local UAT installation and by the scheduled command hris:backup of IT on a server.
 */
class BackupService
{
    public function dir(): string
    {
        return rtrim((string) (config('hris.backup_dir') ?: storage_path('hris-backups')), '\\/');
    }

    /** Makes the backup and gives its file name; with $gzip the file is compressed (.sql.gz). */
    public function make(bool $gzip = false): string
    {
        $dir = $this->dir();
        if (! is_dir($dir) && ! @mkdir($dir, 0700, true)) {
            throw new RuntimeException('BACKUP_FOLDER');
        }
        $c = config('database.connections.hris_owner');
        if (($c['username'] ?? '') === '') {
            $c = config('database.connections.hris');
        }
        $name = 'hris_backup_'.date('Ymd_His').'.sql';
        $file = $dir.DIRECTORY_SEPARATOR.$name;
        // the password goes in a short-lived option file, not on the command line
        $opt = tempnam(sys_get_temp_dir(), 'hrb');
        file_put_contents($opt, "[client]\nuser=\"".addcslashes((string) $c['username'], '"\\')."\"\npassword=\"".addcslashes((string) $c['password'], '"\\')."\"\nhost=".$c['host']."\nport=".$c['port']."\n");
        try {
            $p = new Process([$this->dumpBinary(), '--defaults-extra-file='.$opt, '--single-transaction', '--routines', '--triggers', '--result-file='.$file, $c['database']],
                // Windows: without SystemRoot the tool cannot open a network connection (error 10106), and the web server does not pass it on
                null, PHP_OS_FAMILY === 'Windows' ? ['SystemRoot' => getenv('SystemRoot') ?: ($_SERVER['SystemRoot'] ?? 'C:\\Windows')] : []);
            $p->setTimeout(1800);
            $p->run();
        } finally {
            @unlink($opt);
        }
        if (! $p->isSuccessful() || ! is_file($file)) {
            @unlink($file);
            // for IT: what the dump tool said, without the password
            Log::error('HRIS backup failed', ['exit' => $p->getExitCode(), 'tool' => $this->dumpBinary(),
                'error' => mb_substr(str_replace((string) $c['password'], '***', $p->getErrorOutput().' '.$p->getOutput()), 0, 1000)]);
            throw new RuntimeException('BACKUP_FAILED');
        }
        if (! $gzip) {
            return $name;
        }
        $in = fopen($file, 'rb');
        $out = gzopen($file.'.gz', 'wb6');
        while (! feof($in)) {
            gzwrite($out, fread($in, 1048576));
        }
        fclose($in);
        gzclose($out);
        @chmod($file.'.gz', 0600);
        unlink($file);

        return $name.'.gz';
    }

    /** Deletes the backups of HRIS older than the given days; gives how many were deleted. */
    public function prune(int $days): int
    {
        $n = 0;
        foreach (glob($this->dir().DIRECTORY_SEPARATOR.'hris_backup_*.sql*') ?: [] as $f) {
            if (preg_match('/hris_backup_\d{8}_\d{6}\.sql(\.gz)?$/', $f) && filemtime($f) < time() - $days * 86400 && @unlink($f)) {
                $n++;
            }
        }

        return $n;
    }

    private function dumpBinary(): string
    {
        if ($bin = config('hris.dump_bin')) {
            return $bin;
        }
        // a local installation keeps MariaDB next to the program (hris-tools); a server has mysqldump on the PATH
        foreach ([base_path('../hris-tools/mariadb/bin/mariadb-dump.exe'), base_path('../hris-tools/mariadb/bin/mysqldump.exe')] as $f) {
            if (is_file($f)) {
                return $f;
            }
        }

        return 'mysqldump';
    }
}
