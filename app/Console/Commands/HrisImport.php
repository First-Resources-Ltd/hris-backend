<?php

namespace App\Console\Commands;

use App\Services\Hris\ImportService;
use Illuminate\Console\Command;
use RuntimeException;

class HrisImport extends Command
{
    protected $signature = 'hris:import {file : backup of port 3100}';

    protected $description = 'Takes a backup of port 3100 into an empty database. The file is only read; only counts are shown';

    public function handle(ImportService $import): int
    {
        ini_set('memory_limit', '1024M');
        $in = json_decode((string) @file_get_contents((string) $this->argument('file')), true, 512);
        if (! is_array($in['db'] ?? null) || empty($in['db']['/personal_data_center'])) {
            $this->error('This is not a backup of port 3100.');

            return self::FAILURE;
        }
        try {
            foreach ($import->run($in['db']) as $what => $n) {
                $this->line("$what: $n");
            }
        } catch (RuntimeException $e) {
            // a database error can contain data, so only its place is shown
            $this->error($e::class === RuntimeException::class ? $e->getMessage()
                : 'Nothing was saved ('.$e::class.' '.$e->getCode().', '.(preg_match("/column '([a-z_]+)'|for key '([a-z_.]+)'|field '([a-z_]+)'/i", $e->getMessage(), $m) ? implode('', array_slice($m, 1)) : '-').').');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
