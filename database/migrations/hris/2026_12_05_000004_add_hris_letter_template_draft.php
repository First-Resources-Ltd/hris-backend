<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Letter Templates (the user, 05-12-2026): a saved format is a Draft until it is checked and posted; only an Active format
// prints letters. The formats saved before stay Active.
return new class extends Migration
{
    protected $connection = 'hris_owner';

    public function up(): void
    {
        DB::connection($this->connection)->statement("ALTER TABLE letter_templates MODIFY status ENUM('Draft','Active','Inactive','Deleted') NOT NULL DEFAULT 'Draft'");
    }

    public function down(): void
    {
        DB::connection($this->connection)->statement("UPDATE letter_templates SET status = 'Inactive' WHERE status = 'Draft'");
        DB::connection($this->connection)->statement("ALTER TABLE letter_templates MODIFY status ENUM('Active','Inactive','Deleted') NOT NULL DEFAULT 'Active'");
    }
};
