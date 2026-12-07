<?php

namespace App\Console\Commands;

use App\Services\Hris\LegacyFullImport;
use Illuminate\Console\Command;
use RuntimeException;

class HrisFullImport extends Command
{
    protected $signature = 'hris:full-import {--dry : only count what would be taken, change nothing}';

    protected $description = 'Port 3300 only: takes the full backup of the old HRIS (u7165805_*) into hris_full; the masters and settings of port 3200 stay. Only counts are shown';

    public function handle(LegacyFullImport $import): int
    {
        try {
            foreach ($import->run(fn (string $t) => $this->line($t), (bool) $this->option("dry")) as $what => $n) {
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
