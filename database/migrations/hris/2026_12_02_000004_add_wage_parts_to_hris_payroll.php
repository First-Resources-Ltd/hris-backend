<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The user decided on 02-12-2026 that the monthly salary is paid in two parts: Upah (wage, around the 25th) and Non Upah
// (around the 1st of the next month). Each part has its own transfer, payment and bank file. THR stays one part.
return new class extends Migration
{
    protected $connection = 'hris_owner';

    public function up(): void
    {
        $s = Schema::connection($this->connection);
        $s->table('payroll_payments', function (Blueprint $t) {
            $t->enum('part', ['All', 'Upah', 'Non Upah'])->default('All')->after('sequence');
        });
        $s->table('payroll_runs', function (Blueprint $t) {
            $t->date('nu_transfer_date')->nullable()->after('payment_date');
            $t->date('nu_payment_date')->nullable()->after('nu_transfer_date');
        });
    }

    public function down(): void
    {
        $s = Schema::connection($this->connection);
        $s->table('payroll_payments', fn (Blueprint $t) => $t->dropColumn('part'));
        $s->table('payroll_runs', fn (Blueprint $t) => $t->dropColumn(['nu_transfer_date', 'nu_payment_date']));
    }
};
