<?php

use App\Services\Hris\SalaryVault;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// The last working day of a leaver, from the posted termination (the user, 05-12-2026): the user ID and ESS of the
// employee stop the day after the last working day or the effective date, whichever comes first. Filled now for the
// terminations already posted.
return new class extends Migration
{
    protected $connection = 'hris_owner';

    public function up(): void
    {
        $db = DB::connection($this->connection);
        $db->statement('ALTER TABLE employees ADD COLUMN last_working_date DATE NULL AFTER resign_date');
        $vault = app(SalaryVault::class);
        foreach ($db->table('transactions')->where('type', '/employee_termination')->where('status', 'Posted')->orderBy('id')->get(['employee_id', 'data']) as $t) {
            try {
                $d = $vault->openJson(json_decode((string) $t->data, true) ?: [], SalaryVault::purpose('transactions.data', (int) $t->employee_id));
            } catch (\Throwable) {
                continue;
            }
            $day = (string) ($d['tanggal_kerja_terakhir'] ?? '');
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) {
                $db->table('employees')->where('id', $t->employee_id)->where(fn ($q) => $q->whereNull('join_date')->orWhere('join_date', '<=', $day))->update(['last_working_date' => $day]);
            }
        }
    }

    public function down(): void
    {
        DB::connection($this->connection)->statement('ALTER TABLE employees DROP COLUMN last_working_date');
    }
};
