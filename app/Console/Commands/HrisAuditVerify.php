<?php

namespace App\Console\Commands;

use App\Services\Hris\AuditService;
use Illuminate\Console\Command;

class HrisAuditVerify extends Command
{
    protected $signature = 'hris:audit-verify';

    protected $description = 'Checks that no audit row was changed or removed';

    public function handle(AuditService $audit): int
    {
        $r = $audit->verify();
        $r['problem'] ? $this->error($r['problem']) : $this->info($r['rows'].' audit rows are complete and unchanged.');

        return $r['problem'] ? self::FAILURE : self::SUCCESS;
    }
}
