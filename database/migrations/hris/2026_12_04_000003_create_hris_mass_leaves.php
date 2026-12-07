<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Mass Leave (Cuti Bersama), as in the vendor HRIS (the user, 04-12-2026): one day of annual leave is taken from all active
// employees at once, after a check. The days are rows of leave_entries that point to the mass leave, so Cancel reverses them.
return new class extends Migration
{
    protected $connection = 'hris_owner';

    public function up(): void
    {
        $s = Schema::connection($this->connection);
        $s->create('mass_leaves', function (Blueprint $t) {
            $t->id();
            $t->string('number', 30)->unique();
            $t->date('leave_date')->index();
            $t->unsignedSmallInteger('entitlement_year');
            $t->string('description', 500);
            $t->string('company_code', 50)->nullable();
            $t->enum('status', ['Posted', 'Canceled'])->default('Posted');
            $t->unsignedInteger('employees')->default(0);
            $t->unsignedInteger('skipped')->default(0);
            $t->string('cancel_reason', 500)->nullable();
            $t->dateTime('canceled_at', 3)->nullable();
            $t->unsignedBigInteger('canceled_by')->nullable();
            $t->unsignedInteger('version')->default(1);
            $t->dateTime('created_at', 3)->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->dateTime('updated_at', 3)->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
        });
        $s->table('leave_entries', function (Blueprint $t) {
            $t->foreignId('mass_leave_id')->nullable()->after('source_transaction_id')->constrained('mass_leaves');
        });
    }

    public function down(): void
    {
        $s = Schema::connection($this->connection);
        $s->table('leave_entries', function (Blueprint $t) {
            $t->dropConstrainedForeignId('mass_leave_id');
        });
        $s->dropIfExists('mass_leaves');
    }
};
