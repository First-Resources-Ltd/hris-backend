<?php

namespace App\Services\Hris\Transactions;

use App\Http\Controllers\Hris\HrisStop;
use App\Services\Hris\HrisTime;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * A transaction that changes the employee. Posting writes down every column it changed, with the value before and after.
 * Unposting only puts back those columns, and only when nothing else changed them later.
 */
abstract class EmployeeModule extends Module
{
    /** @param array<string, ?string> $values column => new value */
    protected function change(object $employee, array $values, object $user): array
    {
        $changes = [];
        foreach ($values as $column => $value) {
            $value = $value === '' ? null : $value;
            if ((string) $employee->{$column} !== (string) $value) {
                $changes[$column] = [$employee->{$column}, $value];
            }
        }
        $this->write($employee, array_map(fn ($c) => $c[1], $changes), $user);

        return ['employee' => $changes];
    }

    public function unpost(object $row, array $data, array $undo, object $user): void
    {
        // an imported posting has no list of changes, so it is not known what to put back
        $changes = $undo['employee'] ?? throw new HrisStop(409, 'BLOCKED', 'This transaction was not posted on this server, so it cannot be unposted. Correct it with a new transaction.');
        $db = DB::connection('hris');
        $employee = $db->table('employees')->where('id', $row->employee_id)->lockForUpdate()->first()
            ?? throw new LogicException('A posted transaction has no employee.');
        // also when a later posting put the same value back: the postings are undone in the opposite order
        $later = $db->table('transactions')->where('employee_id', $row->employee_id)->where('status', 'Posted')->where('id', '<>', $row->id)
            ->where(fn ($q) => $q->where('posted_at', '>', $row->posted_at)->orWhere(fn ($w) => $w->where('posted_at', $row->posted_at)->where('id', '>', $row->id)))
            ->whereNotNull('undo_data')->orderByDesc('posted_at')->lockForUpdate()->get(['number', 'undo_data']);
        foreach ($later as $t) {
            if (array_intersect_key(json_decode($t->undo_data, true)['employee'] ?? [], $changes)) {
                throw new HrisStop(409, 'BLOCKED', 'A later transaction ('.($t->number ?? 'without a number').') changed the same data. Unpost that transaction first.');
            }
        }
        foreach ($changes as $column => [, $after]) {
            if ((string) $employee->{$column} !== (string) $after) {
                throw new HrisStop(409, 'BLOCKED', 'The data of this employee was changed after this posting ('.str_replace('_', ' ', $column).'). Correct it with a new transaction.');
            }
        }
        $this->write($employee, array_map(fn ($c) => $c[0], $changes), $user);
    }

    private function write(object $employee, array $values, object $user): void
    {
        if ($values) {
            DB::connection('hris')->table('employees')->where('id', $employee->id)
                ->update($values + ['version' => $employee->version + 1, 'updated_at' => HrisTime::now(), 'updated_by' => $user->id]);
        }
    }
}
