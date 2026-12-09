<?php

namespace App\Services\Hris\Transactions;

use App\Services\Hris\HrisTime;
use App\Services\Hris\Payroll\Q;
use App\Services\Hris\SalaryVault;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Loan. Posting makes the loan in employee_loans. Unposting keeps that row: a loan only counts while its transaction is
 * Posted, and posting again writes the same row again. Amounts are calculated as decimals, never as floats.
 */
class LoanModule extends Module
{
    public function prepare(array $data, ?object $employee = null): array
    {
        $data['tenor'] = $data['tenor'] === '' ? '1' : $data['tenor'];
        // whole rupiah, rounded up as the old HRIS; the last installment is the rest of the loan (LoanSchedule)
        if ($data['amount_per_month'] === '' && preg_match('/^[1-9]\d{0,11}$/', $data['tenor'])) {
            $data['amount_per_month'] = Q::text(Q::ceil(Q::div($data['total'], $data['tenor'])));
        }

        return $data;
    }

    public function problems(array $data, object $employee, ?int $id): array
    {
        $out = [];
        if ($this->policies->value('loan', 'multi') !== 'Yes' && $this->hasLoan($employee, $id)) {
            $out['loan_type'] = 'This employee already has an active loan (Loan Policy).';
        }

        return $out;
    }

    public function post(object $row, array $data, object $employee, object $user): array
    {
        $vault = app(SalaryVault::class);
        $seal = fn (string $column, string $amount) => $vault->seal(SalaryVault::purpose('employee_loans.'.$column, $employee->id), $amount);
        $values = [
            'employee_id' => $employee->id, 'loan_type_code' => $data['loan_type'], 'handover_date' => $data['handover_date'] === '' ? null : $data['handover_date'],
            'first_installment_period' => substr($data['effective_date'], 0, 7), 'principal_amount_encrypted' => $seal('principal_amount', $data['total']),
            'original_tenor' => $data['tenor'], 'tenor' => $data['tenor'], 'installment_amount_encrypted' => $seal('installment_amount', $data['amount_per_month']),
        ];
        $db = DB::connection('hris');
        $loan = $db->table('employee_loans')->where('transaction_id', $row->id)->lockForUpdate()->first(['id', 'version']);
        if ($loan) {
            $db->table('employee_loans')->where('id', $loan->id)->update($values + ['version' => $loan->version + 1, 'updated_at' => HrisTime::now(), 'updated_by' => $user->id]);

            return ['loan_id' => $loan->id];
        }

        return ['loan_id' => $db->table('employee_loans')->insertGetId($values + ['transaction_id' => $row->id, 'created_at' => HrisTime::now(), 'created_by' => $user->id])];
    }

    public function blocked(object $row, array $data): ?string
    {
        $loan = DB::connection('hris')->table('employee_loans')->where('transaction_id', $row->id)->lockForUpdate()->first(['id', 'eliminated_at'])
            ?? throw new LogicException('A posted loan has no loan record.');
        if ($loan->eliminated_at !== null) {
            return 'This loan is eliminated. Unpost the elimination first.';
        }
        // every change must be reversed; a reversal itself is not a reason to refuse
        $changes = DB::connection('hris')->table('employee_loan_changes')->where('loan_id', $loan->id)->lockForUpdate()->get(['id', 'type', 'reversal_of_id']);
        $reversed = $changes->pluck('reversal_of_id')->filter()->all();
        if ($changes->contains(fn ($c) => $c->type !== 'Reversal' && ! in_array($c->id, $reversed, false))) {
            return 'This loan already has installments or payments. Reverse them first.';
        }

        return $this->paid((int) $row->employee_id, $data['effective_date']);
    }

    private function hasLoan(object $employee, ?int $id): bool
    {
        $ids = $this->others('/employee_loan', $employee, $id)->pluck('id')->all();
        // a loan that was paid off before its end (eliminated) is not active
        $gone = DB::connection('hris')->table('employee_loans')->whereIn('transaction_id', $ids)->whereNotNull('eliminated_at')->lockForUpdate()->pluck('transaction_id')->all();

        return array_diff($ids, $gone) !== [];
    }
}
