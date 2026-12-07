<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class HrisHasUsers extends Command
{
    public const NONE = 3;

    protected $signature = 'hris:has-users';

    protected $description = 'Exit code 0 = there are users, 3 = there are no users yet';

    public function handle(): int
    {
        return DB::connection('hris')->table('users')->exists() ? self::SUCCESS : self::NONE;
    }
}
