<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// The user decided on 02-12-2026 that a transaction that was never approved may be deleted. It gets the status Deleted:
// it is gone from every list, and the audit keeps who deleted it and when.
return new class extends Migration
{
    protected $connection = 'hris_owner';

    public function up(): void
    {
        DB::connection($this->connection)->statement("ALTER TABLE transactions MODIFY status ENUM('Open', 'Approved', 'Posted', 'Canceled', 'Deleted') NOT NULL DEFAULT 'Open'");
    }

    public function down(): void
    {
        DB::connection($this->connection)->statement("ALTER TABLE transactions MODIFY status ENUM('Open', 'Approved', 'Posted', 'Canceled') NOT NULL DEFAULT 'Open'");
    }
};
