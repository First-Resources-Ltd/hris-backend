<?php

namespace App\Services\Hris\Transactions;

/**
 * Other Income & Deduction: Editable items for one payroll month. The performance allowance (TP) can also be uploaded
 * here; that amount replaces the calculated one, so there is only one per employee and month.
 */
class OtherIncomeModule extends Module
{
    private const WHERE = ['Individual' => 'Individual Salary Changes', 'Items by Criteria' => 'Salary by Criteria', 'Items by Schedule' => 'Salary by Schedule'];

    public function problems(array $data, object $employee, ?int $id): array
    {
        $code = $data['kode_komponen_gaji'];
        $item = $this->master('/komponen_gaji', $code) ?? [];
        $method = (string) ($item['metode'] ?? '');
        $tp = $code === $this->policies->value('pay', 'tp_code');
        if ($method !== 'Editable' && ! $tp) {
            $system = (string) ($item['sistem'] ?? '');
            $use = $system !== '' ? ": it is calculated by $system" : (isset(self::WHERE[$method]) ? ': use '.self::WHERE[$method] : '');

            return ['kode_komponen_gaji' => "$code is not an Editable item$use."];
        }
        if ($tp) {
            $other = $this->others('/ScreenSalaryAdjustment', $employee, $id)->where('period', $data['periode'])->get(['data'])
                ->contains(fn ($o) => (json_decode($o->data, true)['kode_komponen_gaji'] ?? '') === $code);
            if ($other) {
                return ['kode_komponen_gaji' => "This employee already has $code for {$data['periode']}. Cancel that record first."];
            }
        }
        $paid = $this->paid((int) $employee->id, $data['periode'], $data['periode']);

        return $paid ? ['periode' => $paid] : [];
    }

    public function blocked(object $row, array $data): ?string
    {
        return $this->paid((int) $row->employee_id, $data['periode'], $data['periode']);
    }
}
