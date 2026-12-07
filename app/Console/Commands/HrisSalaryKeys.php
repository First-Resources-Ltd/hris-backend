<?php

namespace App\Console\Commands;

use App\Services\Hris\SalaryStore;
use App\Services\Hris\SalaryVault;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class HrisSalaryKeys extends Command
{
    protected $signature = 'hris:salary-keys
        {--reseal : encrypt all amounts again with HRIS_SALARY_KEY; put the previous key in HRIS_SALARY_OLD_KEYS first}
        {--key-file= : open the amounts with the keys of this file instead of the keys of the server}
        {--export= : new CSV file for the opened amounts; needs --key-file}';

    protected $description = 'Checks that every salary amount can be opened. Never shows a key or an amount';

    public function handle(): int
    {
        $keyFile = (string) $this->option('key-file');
        $export = (string) $this->option('export');
        if ($this->option('reseal') && ($keyFile !== '' || $export !== '')) {
            return $this->stop('--reseal only works with the keys of the server.');
        }
        if ($export !== '' && $keyFile === '') {
            return $this->stop('--export needs --key-file. Only the owner of the key can export the amounts.');
        }
        try {
            if ($keyFile !== '') {
                preg_match_all('/^HRIS_SALARY_(KEY|OLD_KEYS)=(\S*)\s*$/m', (string) @file_get_contents($keyFile), $m);
                $keys = array_combine($m[1], $m[2]);
                if (empty($keys['KEY'])) {
                    return $this->stop('This is not a salary key file.');
                }
                config(['hris.salary_key' => $keys['KEY'], 'hris.salary_old_keys' => $keys['OLD_KEYS'] ?? '']);
            }
            $store = app(SalaryStore::class);
            if ($this->option('reseal')) {
                $this->info($store->reseal().' places were encrypted again.');
            }
            $n = $store->check(DB::connection('hris'));
            if ($export !== '') {
                $this->export($store, $export);
            }
        } catch (RuntimeException $e) {
            // a database error can contain data, so only our own messages are shown
            return $this->stop($e::class === RuntimeException::class ? $e->getMessage() : 'The amounts could not be read ('.$e::class.').');
        }
        $this->info("All $n places can be opened. Newest key: ".app(SalaryVault::class)->keyIds()[0]);

        return self::SUCCESS;
    }

    private function export(SalaryStore $store, string $file): void
    {
        $h = @fopen($file, 'x') ?: throw new RuntimeException('The export file already exists or cannot be created.');
        try {
            $vault = app(SalaryVault::class);
            $db = DB::connection('hris');
            $no = $db->table('employees')->pluck('employee_no', 'id');
            fwrite($h, "\xEF\xBB\xBF");
            fputcsv($h, ['Table', 'Row ID', 'Employee ID / Record', 'Column', 'Value'], ',', '"', '');
            foreach ($store->all($db) as $x) {
                $value = $x['json'] ? json_encode($vault->openJson((array) json_decode($x['value'], true), $x['purpose']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                    : $vault->open($x['purpose'], $x['value']);
                $owner = in_array($x['table'], ['master_records', 'audit_logs'], true) ? $x['owner'] : ($no[$x['owner']] ?? $x['owner']);
                // Excel must not read a text as a formula
                $safe = fn (string $v) => preg_match('/^[=+@\t\r]|^-(?![\d.]+$)/', $v) ? "'".$v : $v;
                if (fputcsv($h, [$x['table'], $x['id'], $safe($owner), $x['column'], $safe($value)], ',', '"', '') === false) {
                    throw new RuntimeException('The export file cannot be written.');
                }
            }
            fclose($h);
        } catch (\Throwable $e) {
            fclose($h);
            unlink($file);
            throw $e;
        }
        $this->info('The opened amounts were saved. Delete the file after use.');
    }

    private function stop(string $text): int
    {
        $this->error($text);

        return self::FAILURE;
    }
}
