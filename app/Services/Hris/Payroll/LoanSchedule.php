<?php

namespace App\Services\Hris\Payroll;

use App\Services\Hris\SalaryVault;
use Brick\Math\BigRational;
use Illuminate\Support\Facades\DB;

/**
 * The installments of a loan, also when a THR paid part of it (THR Process Entry, Loan by Schedule or by Percentage, as Blue;
 * the user, 06-12-2026). A THR payment "THR" keeps the installment of that month in the monthly payroll (Seq = THR month);
 * "THR>" takes the place of it, so the schedule goes on from the next month (Seq > THR month).
 * A loan without THR payments keeps its schedule exactly as before: tenor installments from the first period.
 *
 * $l = ['from' => 'Y-m', 'tenor' => int, 'amount' => installment, 'principal' => total, 'pays' => [['period' => 'Y-m', 'amount' => x, 'next' => bool]]]
 */
final class LoanSchedule
{
    /** @return array{due:BigRational, n:int, left:BigRational, done:bool} the installment of month $p, the installments through $p, the balance after $p */
    public static function at(array $l, string $p): array
    {
        $tenor = ((int) ($l['tenor'] ?? 0)) ?: 1;
        $pays = $l['pays'] ?? [];
        if ($pays === []) {
            $in = $l['from'] <= $p && Rules::months($l['from'], $p) < $tenor;
            $n = max(0, min($tenor, Rules::months($l['from'], $p) + 1));
            $principal = Q::n($l['principal'] ?? 0);
            $due = $in ? Q::n($l['amount']) : Q::n(0);
            // the last installment is the rest of the loan, as the old HRIS (e.g. 361,667 + 361,667 + 361,666 = 1,085,000)
            if ($in && $n === $tenor && Q::pos($principal)) {
                $due = Q::max(0, Q::sub($principal, Q::mul($tenor - 1, $l['amount'])));
            }

            return ['due' => $due, 'n' => $n, 'done' => $n >= $tenor,
                'left' => $n >= $tenor ? Q::n(0) : Q::max(0, Q::sub($principal, Q::mul($n, $l['amount'])))];
        }
        $left = Q::n($l['principal'] ?? 0);
        foreach ($pays as $x) {
            if ($x['period'] < $l['from'] && $x['period'] <= $p) {
                $left = Q::sub($left, $x['amount']);
            }
        }
        $n = 0;
        $due = Q::n(0);
        for ($m = $l['from']; $m <= $p && $n < $tenor; $m = Rules::month($m, 1)) {
            $skip = false;
            foreach ($pays as $x) {
                if ($x['period'] === $m) {
                    $left = Q::sub($left, $x['amount']);
                    $skip = $skip || $x['next'];
                }
            }
            if ($skip) {
                continue;
            }
            $n++;
            // the last installment is the rest of the loan (as the old HRIS); the others the installment, never more than the rest
            $d = $n === $tenor && Q::pos($l['principal'] ?? 0) ? Q::max(0, $left) : Q::min($l['amount'], Q::max(0, $left));
            $left = Q::sub($left, $d);
            if ($m === $p) {
                $due = $d;
            }
        }
        return ['due' => $due, 'n' => $n, 'done' => $n >= $tenor, 'left' => $n >= $tenor ? Q::n(0) : Q::max(0, $left)];
    }

    /** The balance a THR of month $p can still pay: after the installments before $p and every THR payment up to $p. */
    public static function leftFor(array $l, string $p): BigRational
    {
        $before = self::at($l, Rules::month($p, -1));
        if ($before['done']) {
            return Q::n(0);
        }
        $left = $before['left'];
        foreach ($l['pays'] ?? [] as $x) {
            if ($x['period'] === $p) {
                $left = Q::sub($left, $x['amount']);
            }
        }

        return Q::max(0, $left);
    }

    /**
     * The THR payments of loans that are not reversed.
     *
     * @param  array<int, int>  $owners  loan id => employee id
     * @return array<int, array<int, array{period:string, amount:BigRational, next:bool}>> loan id => payments
     */
    public static function pays(array $owners, SalaryVault $vault): array
    {
        if ($owners === []) {
            return [];
        }
        $db = DB::connection('hris');
        $out = [];
        foreach (array_chunk(array_keys($owners), 1000) as $ids) {
            $rows = $db->table('employee_loan_changes as c')->whereIn('c.loan_id', $ids)->where('c.type', 'Payment')->whereIn('c.source_type', ['THR', 'THR>'])
                ->whereNotExists(fn ($q) => $q->from('employee_loan_changes as r')->whereColumn('r.reversal_of_id', 'c.id'))->orderBy('c.id')
                ->get(['c.loan_id', 'c.period', 'c.source_type', 'c.amount_encrypted']);
            foreach ($rows as $r) {
                $out[$r->loan_id][] = ['period' => (string) $r->period, 'next' => $r->source_type === 'THR>',
                    'amount' => Q::n($vault->open(SalaryVault::purpose('employee_loan_changes.amount', $owners[$r->loan_id]), $r->amount_encrypted))];
            }
        }

        return $out;
    }
}
