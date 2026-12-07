<?php

namespace App\Services\Hris;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Limits a query to the employees a user may see. Every read and change of employee data starts here. */
class EmployeeScope
{
    /** An employee who was unposted in New Employee has this in front of the id instead of an employee ID. */
    public const UNPOSTED = '~';

    public function __construct(private AccessService $access)
    {
    }

    public function employees(object $user): Builder
    {
        $q = DB::connection('hris')->table('employees')->where('employees.employee_no', 'not like', self::UNPOSTED.'%');
        foreach ($this->limits($user) as [$part, $allowed]) {
            $q->whereIn('employees.'.($part === 'location' ? 'physical_location_code' : $part.'_code'), $allowed);
        }

        return $q;
    }

    /**
     * Transactions, joined with their employee. Both the organization in the transaction and the employee of today must be
     * in the scope. A candidate has no employee yet, so only the organization in the transaction counts.
     */
    public function transactions(object $user): Builder
    {
        $q = DB::connection('hris')->table('transactions')->leftJoin('employees', 'employees.id', '=', 'transactions.employee_id')->where('transactions.status', '<>', 'Deleted');
        $limits = $this->limits($user);
        foreach ($limits as [$part, $allowed]) {
            $q->whereIn('transactions.'.$part.'_code', $allowed);
        }
        if ($limits) {
            $q->where(fn ($w) => $w->whereNull('transactions.employee_id')->orWhere(function ($e) use ($limits) {
                foreach ($limits as [$part, $allowed]) {
                    $e->whereIn('employees.'.($part === 'location' ? 'physical_location_code' : $part.'_code'), $allowed);
                }
            }));
        }

        return $q;
    }

    /** Whether the user may work with this organization. @param array<string, string> $org company, location, department, job_level */
    public function allows(object $user, array $org): bool
    {
        foreach ($this->limits($user) as [$part, $allowed]) {
            if (! in_array(mb_strtolower($org[$part]), array_map('mb_strtolower', $allowed), true)) {
                return false;
            }
        }

        return true;
    }

    /** @return array<int, array{0:string, 1:string[]}> an empty list of codes means: nothing */
    private function limits(object $user): array
    {
        $s = $this->access->dataScope($user);
        if ($s['all']) {
            return [];
        }
        $out = [];
        foreach (['company' => $s['companies'], 'location' => $s['loc'], 'job_level' => $s['jl'], 'department' => $s['org']] as $part => $allowed) {
            if ($allowed !== null) {
                $out[] = [$part, $allowed];
            }
        }
        if ($s['dep']) {
            $out[] = ['department', $this->ownDepartments($user)];
        }

        return $out;
    }

    /** The department of the user and every department below it. Without an employee or department: none. */
    public function ownDepartments(object $user): array
    {
        $db = DB::connection('hris');
        $own = $user->employee_no === null ? null : $db->table('employees')->where('employee_no', $user->employee_no)->value('department_code');
        if ($own === null) {
            return [];
        }
        $below = [];
        foreach ($db->table('master_records')->where('collection', '/department')->whereNotNull('parent_key')->get(['record_key', 'parent_key']) as $d) {
            $below[mb_strtolower($d->parent_key)][] = $d->record_key;
        }
        $out = [mb_strtolower($own) => $own];
        for ($todo = [$own]; $todo;) {
            foreach ($below[mb_strtolower(array_pop($todo))] ?? [] as $d) {
                if (! isset($out[mb_strtolower($d)])) {
                    $out[mb_strtolower($d)] = $d;
                    $todo[] = $d;
                }
            }
        }

        return array_values($out);
    }
}
