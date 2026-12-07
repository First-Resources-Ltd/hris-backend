<?php

namespace App\Console\Commands;

use App\Services\Hris\Bridge\LegacySync;
use Illuminate\Console\Command;

/** Fills the old HRIS databases with the data of HRIS for the apps of the other team (the user, 04-12-2026). Every 5 minutes when HRIS_LEGACY=on. */
class HrisLegacySync extends Command
{
    protected $signature = 'hris:legacy-sync';

    protected $description = 'Fills the old HRIS databases (hr_master, hr_transaksi) with the data of HRIS';

    public function handle(LegacySync $sync): int
    {
        if (! config('hris_legacy.enabled')) {
            $this->info('The old databases are off (HRIS_LEGACY). Nothing was done.');

            return self::SUCCESS;
        }
        foreach ($sync->run() as $table => $rows) {
            $this->line($table.': '.($rows === null ? 'not in this database, left out' : $rows.' rows'));
        }

        return self::SUCCESS;
    }
}
