<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// A salary without an active bank account (none, or the account made inactive to hold the salary) is not paid when the
// payment is confirmed: it stays "Not paid" until it is paid on its own (the user, 04-12-2026).
return new class extends Migration
{
    protected $connection = 'hris_owner';

    public function up(): void
    {
        DB::connection($this->connection)->statement("ALTER TABLE payroll_payments MODIFY status ENUM('Prepared','Paid','Not paid','Canceled') NOT NULL DEFAULT 'Prepared'");
    }

    public function down(): void
    {
        DB::connection($this->connection)->statement("UPDATE payroll_payments SET status = 'Prepared' WHERE status = 'Not paid'");
        DB::connection($this->connection)->statement("ALTER TABLE payroll_payments MODIFY status ENUM('Prepared','Paid','Canceled') NOT NULL DEFAULT 'Prepared'");
    }
};
