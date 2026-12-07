<?php

namespace App\Console\Commands;

use App\Services\Hris\EmployeeStatus;
use Illuminate\Console\Command;

/** Employees whose resign date has passed become Inactive (also done on the first request of each day). */
class HrisEmployeeStatus extends Command
{
    protected $signature = 'hris:employee-status';

    protected $description = 'Make Inactive the employees whose posted termination date has passed';

    public function handle(EmployeeStatus $status): int
    {
        $this->info($status->sync().' employee(s) made Inactive.');

        return self::SUCCESS;
    }
}
