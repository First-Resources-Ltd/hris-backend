<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// The user decided on 05-12-2026 that a master record never used can be deleted. The application account may not delete rows,
// so the record is marked Deleted and is never read again.
return new class extends Migration
{
    protected $connection = 'hris_owner';

    public function up(): void
    {
        DB::connection($this->connection)->statement("ALTER TABLE master_records MODIFY status ENUM('Active','Inactive','Deleted') NOT NULL DEFAULT 'Active'");
    }

    public function down(): void
    {
        DB::connection($this->connection)->statement("ALTER TABLE master_records MODIFY status ENUM('Active','Inactive') NOT NULL DEFAULT 'Active'");
    }
};
