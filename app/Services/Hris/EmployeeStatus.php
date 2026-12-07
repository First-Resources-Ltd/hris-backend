<?php

namespace App\Services\Hris;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * An employee with a posted termination stays Active until the resign date (termination in progress) and becomes Inactive
 * the day after (the user, 05-12-2026). Only employees whose resign date is the effective date of a posted termination change;
 * a rehired employee (join date after the resign date) does not.
 */
class EmployeeStatus
{
    /** @return int the employees made Inactive */
    public function sync(): int
    {
        $db = DB::connection('hris');
        $ids = $db->table('employees as e')->where('e.employment_status', 'Active')->whereNotNull('e.resign_date')->whereNotNull('e.termination_code')
            ->where('e.resign_date', '<', HrisTime::today())->whereColumn('e.resign_date', '>=', 'e.join_date')
            ->whereExists(fn ($q) => $q->from('transactions as t')->whereColumn('t.employee_id', 'e.id')->where('t.type', '/employee_termination')
                ->where('t.status', 'Posted')->whereColumn('t.effective_date', 'e.resign_date'))
            ->pluck('e.id')->all();
        if ($ids) {
            $db->table('employees')->whereIn('id', $ids)->where('employment_status', 'Active')->update(['employment_status' => 'Inactive', 'updated_at' => HrisTime::now()]);
        }

        return count($ids);
    }

    /** once a day, on the first request of the day */
    public function daily(): void
    {
        if (Cache::add('hris.employee-status.'.HrisTime::today(), 1, 90000)) {
            $this->sync();
        }
    }

    /** a posted termination whose resign date has not come yet */
    public static function leaving(object $employee): bool
    {
        return ($employee->employment_status ?? null) === 'Active' && ! empty($employee->resign_date ?? null) && ! empty($employee->termination_code ?? null)
            && (string) $employee->resign_date >= (string) ($employee->join_date ?? '');
    }
}
