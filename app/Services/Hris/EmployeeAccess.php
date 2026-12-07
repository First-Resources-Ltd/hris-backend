<?php

namespace App\Services\Hris;

/**
 * A leaver's access (the user, 05-12-2026): the HRIS user ID and ESS of an employee with a posted termination stop the
 * day after the last working day or the effective date, whichever comes first. The dates of an earlier employment do not
 * count once the employee is rehired (a join date after them).
 */
class EmployeeAccess
{
    /** the last day the employee may still sign in, or null */
    public static function until(?string $joinDate, ?string $resignDate, ?string $lastWorkingDate): ?string
    {
        $days = array_filter([substr((string) $resignDate, 0, 10), substr((string) $lastWorkingDate, 0, 10)], fn ($d) => $d !== '');
        if (! $days) {
            return null;
        }
        $until = min($days);
        $join = substr((string) $joinDate, 0, 10);

        return $join !== '' && $join > $until ? null : $until;
    }

    public static function ended(?string $joinDate, ?string $resignDate, ?string $lastWorkingDate): bool
    {
        $until = self::until($joinDate, $resignDate, $lastWorkingDate);

        return $until !== null && $until < HrisTime::today();
    }

    public static function employeeEnded(?object $e): bool
    {
        return $e !== null && self::ended($e->join_date ?? null, $e->resign_date ?? null, $e->last_working_date ?? null);
    }
}
