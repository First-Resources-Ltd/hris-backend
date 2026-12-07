<?php

namespace App\Services\Hris;

use App\Services\Hris\Payroll\Rules;
use Illuminate\Support\Facades\DB;

/** Annual leave. The balance is the sum of leave_entries; rows are only added, and an undo is a Reversal. */
class LeaveService
{
    public const ANNUAL = 'Annual Leave';

    /** Monday to Friday without the holidays. */
    public function workDays(string $from, string $to): int
    {
        $holidays = DB::connection('hris')->table('master_records')->where('collection', '/trn_hari_libur')->where('status', 'Active')->pluck('data')
            ->map(fn ($d) => (string) (json_decode($d, true)['tanggal'] ?? ''))->all();

        return $to < $from ? 0 : (new Rules(config('hris.policy_default.pay'), $holidays))->workDays($from, $to);
    }

    /** @return array{entitled: string, balance: string} a locking read; the employee is locked, so nobody uses the same days */
    public function balance(int $employee, int $year): array
    {
        $rows = DB::connection('hris')->table('leave_entries')->where('employee_id', $employee)->where('leave_type_code', self::ANNUAL)->where('entitlement_year', $year)
            ->orderBy('id')->lockForUpdate()->get(['id', 'kind', 'days', 'reversal_of_id']);
        $kind = $rows->pluck('kind', 'id');
        $sum = fn ($list) => $list->reduce(fn ($a, $r) => bcadd($a, $r->days, 2), '0');

        return ['entitled' => $sum($rows->filter(fn ($r) => ($r->kind === 'Reversal' ? $kind[$r->reversal_of_id] ?? '' : $r->kind) !== 'Taken')), 'balance' => $sum($rows)];
    }

    public function add(object $user, int $employee, int $year, string $kind, string $days, array $more = []): int
    {
        return DB::connection('hris')->table('leave_entries')->insertGetId($more + ['employee_id' => $employee, 'leave_type_code' => self::ANNUAL, 'entitlement_year' => $year,
            'kind' => $kind, 'days' => $days, 'created_at' => HrisTime::now(), 'created_by' => $user->id]);
    }

    /** The unique index on reversal_of_id lets a row be reversed only once. */
    public function reverse(object $user, int $entry): void
    {
        $r = DB::connection('hris')->table('leave_entries')->where('id', $entry)->lockForUpdate()->first();
        $this->add($user, $r->employee_id, $r->entitlement_year, 'Reversal', bcmul($r->days, '-1', 2), ['reversal_of_id' => $r->id, 'source_transaction_id' => $r->source_transaction_id]);
    }
}
