<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Letter Templates (the user, 05-12-2026): a format may be for one PCN type only (Promotion, Transfer...), as there are
// several letters of PCN. Empty = every type. The code of the master record is kept.
return new class extends Migration
{
    protected $connection = 'hris_owner';

    public function up(): void
    {
        DB::connection($this->connection)->statement('ALTER TABLE letter_templates ADD COLUMN kind_code VARCHAR(50) NULL AFTER process');
    }

    public function down(): void
    {
        DB::connection($this->connection)->statement('ALTER TABLE letter_templates DROP COLUMN kind_code');
    }
};
