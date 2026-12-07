<?php

namespace App\Console\Commands;

use App\Services\Hris\Bridge\LegacyDetailsSync;
use Illuminate\Console\Command;

/** Fills the old family, education, card, job experience and emergency contact tables for the ESS of the other team (the user, 05-12-2026). Every 5 minutes when HRIS_LEGACY=on. */
class HrisLegacyDetails extends Command
{
    protected $signature = 'hris:legacy-details';

    protected $description = 'Fills the old HRIS tables of family, education, identity cards, job experience and emergency contacts with the data of HRIS';

    public function handle(LegacyDetailsSync $sync): int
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
