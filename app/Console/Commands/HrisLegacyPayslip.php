<?php

namespace App\Console\Commands;

use App\Services\Hris\Bridge\LegacyPayslipSync;
use Illuminate\Console\Command;

/** Copies the posted monthly salaries of HRIS to the old payslip tables the ESS of the other team reads (the user, 05-12-2026). Every 5 minutes when HRIS_LEGACY=on. */
class HrisLegacyPayslip extends Command
{
    protected $signature = 'hris:legacy-payslip {--fresh : write every payslip again}';

    protected $description = 'Copies the posted monthly salaries of HRIS to the old payslip tables (trn_gaji_final), with the cut-off dates and the salary components';

    public function handle(LegacyPayslipSync $sync): int
    {
        if (! config('hris_legacy.enabled')) {
            $this->info('The old databases are off (HRIS_LEGACY). Nothing was done.');

            return self::SUCCESS;
        }
        foreach ($sync->run((bool) $this->option('fresh')) as $table => $rows) {
            $this->line($table.': '.($rows === null ? 'not in this database, left out' : $rows.' rows'));
        }

        return self::SUCCESS;
    }
}
