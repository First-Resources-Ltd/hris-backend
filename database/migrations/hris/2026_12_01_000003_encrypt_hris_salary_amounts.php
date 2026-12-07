<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Approved on 1 December 2026 (docs/BACKEND-ENKRIPSI-GAJI.md): salary amounts are only stored encrypted. */
return new class extends Migration
{
    protected $connection = 'hris_owner';

    /** table => column => may be empty */
    private const COLUMNS = [
        'employees' => ['base_salary' => true],
        'transaction_lines' => ['amount' => true, 'previous_amount' => true, 'rate' => true],
        'employee_loans' => ['principal_amount' => false, 'installment_amount' => false, 'eliminated_amount' => true],
        'employee_loan_changes' => ['amount' => false],
    ];

    public function up(): void
    {
        foreach (array_keys(self::COLUMNS) as $table) {
            if (DB::connection($this->connection)->table($table)->exists()) {
                throw new RuntimeException("The table $table has rows. Nothing was changed: existing amounts must be encrypted first.");
            }
        }
        foreach (self::COLUMNS as $table => $columns) {
            Schema::connection($this->connection)->table($table, function (Blueprint $t) use ($columns) {
                foreach ($columns as $name => $empty) {
                    $t->text($name.'_encrypted')->nullable($empty)->after($name);
                    $t->dropColumn($name);
                }
            });
        }
    }

    public function down(): void
    {
        throw new RuntimeException('HRIS tables are not removed by a rollback. Restore a backup instead.');
    }
};
