<?php

namespace App\Services\Hris;

use App\Services\Hris\Payroll\PayrollService;
use Illuminate\Support\Facades\DB;

/**
 * Labor Costing (the user, 04-12-2026). Reads the payroll results of a month (Salary, THR or both) and
 * - the labor cost: Income and company BPJS (Employer) lines, split over the cost centers of the employee in percent;
 * - the payroll journal: Income on the debit account of the item, Employer on its debit and credit account, Deduction and Tax
 *   on the credit account, and the net pay (Income - Deduction - Tax) on the credit account of NET. Debit lines carry the
 *   cost center; credit lines are per account only. So the journal always balances.
 * An employee without a split counts 100 % on the department of the result. Amounts are worked in cents (integers).
 */
class LaborCost
{
    public const NET = 'NET';

    /** slip lines that are company BPJS (Income on the slip and paid by the company) */
    public const COMPANY_BPJS = ['I56', 'I59'];

    public const BPJS_COLUMN = 'BPJS Company';

    public function __construct(private EmployeeScope $scope, private SalaryVault $vault)
    {
    }

    private function db()
    {
        return DB::connection('hris');
    }

    public static function cents(?string $v): int
    {
        $v = trim((string) $v);
        if ($v === '' || ! preg_match('/^(-?)(\d*)(?:\.(\d*))?$/', $v, $m)) {
            return 0;
        }
        $f = str_pad($m[3] ?? '', 3, '0');
        $c = (int) ($m[2] ?: '0') * 100 + (int) substr($f, 0, 2) + ((int) $f[2] >= 5 ? 1 : 0);

        return $m[1] === '-' ? -$c : $c;
    }

    public static function money(int $c): string
    {
        $a = abs($c);
        $s = (string) intdiv($a, 100);
        if ($a % 100) {
            $s .= '.'.rtrim(str_pad((string) ($a % 100), 2, '0', STR_PAD_LEFT), '0');
        }

        return ($c < 0 ? '-' : '').$s;
    }

    /** @return array<string, array{name:string, group:string, iod:string}> */
    public function items(): array
    {
        $out = [];
        foreach ($this->db()->table('master_records')->where('collection', '/komponen_gaji')->where('status', 'Active')->orderBy('record_key')->get(['record_key', 'name', 'data']) as $r) {
            $d = $this->vault->openJson(json_decode((string) $r->data, true) ?: [], SalaryVault::purpose('master_records.data', '/komponen_gaji|'.$r->record_key));
            $out[$r->record_key] = ['name' => (string) ($d['nama'] ?? $r->name ?? $r->record_key), 'group' => (string) ($d['nama_grup_komponen_gaji'] ?? ''), 'iod' => (string) ($d['iod'] ?? '')];
        }

        return $out;
    }

    /** @return array<string, array<string, object>> item => employee type ('' = default) => mapping */
    public function mappings(): array
    {
        $out = [];
        foreach ($this->db()->table('gl_mappings')->where('status', 'Active')->get() as $m) {
            $out[$m->item_code][$m->employee_type_code] = $m;
        }

        return $out;
    }

    /** The split of each employee on a date: employee id => [[cost center, percent]]. */
    public function splits(array $employeeIds, string $date): array
    {
        $out = [];
        foreach (array_chunk($employeeIds, 1000) as $ids) {
            $rows = $this->db()->table('cost_allocations')->whereIn('employee_id', $ids)->where('status', 'Active')->where('effective_from', '<=', $date)
                ->orderBy('employee_id')->orderBy('effective_from')->orderBy('id')->get(['employee_id', 'lines']);
            foreach ($rows as $r) {
                $out[$r->employee_id] = array_map(fn ($l) => [(string) $l['cost_center'], (float) $l['percent']], json_decode($r->lines, true) ?: []);
            }
        }

        return $out;
    }

    /** Splits cents over percents; the last part takes what rounding leaves. @return int[] */
    public static function share(int $c, array $percents): array
    {
        $out = [];
        $left = $c;
        $n = count($percents);
        foreach (array_values($percents) as $i => $p) {
            $part = $i === $n - 1 ? $left : (int) round($c * $p / 100);
            $out[] = $part;
            $left -= $part;
        }

        return $out;
    }

    /**
     * Walks the results of a month. $each gets the result row, its lines [[item, kind, cents]] and its split
     * [[cost center, percent, source]] (source: Allocation or Department).
     *
     * @param  string[]  $types  Salary and/or THR
     */
    public function walk(object $user, string $period, array $types, bool $draft, callable $each): array
    {
        $runs = $this->db()->table('payroll_runs')->where('period', $period)->whereIn('type', $types)->orderBy('id')->get(['id', 'type', 'code', 'status']);
        $runType = $runs->pluck('type', 'id')->all();
        $end = date('Y-m-t', strtotime($period.'-01'));
        $q = $this->db()->table('payroll_results as r')->join('employees as e', 'e.id', '=', 'r.employee_id')
            ->whereIn('r.run_id', $runs->pluck('id')->all() ?: [0])->whereIn('r.status', $draft ? ['Posted', 'Processed'] : ['Posted'])
            ->whereIn('e.id', $this->scope->employees($user)->select('employees.id'));
        $count = 0;
        $q->select(['r.id', 'r.run_id', 'r.employee_id', 'r.status', 'r.totals_encrypted', 'r.company_code', 'r.department_code', 'r.physical_location_code', 'r.employee_type_code',
            'e.employee_no', 'e.full_name', 'e.department_code as e_department', 'e.company_code as e_company', 'e.physical_location_code as e_location', 'e.employee_type_code as e_type'])
            ->chunkById(500, function ($rows) use ($end, $each, $runType, &$count) {
                $splits = $this->splits($rows->pluck('employee_id')->unique()->values()->all(), $end);
                foreach ($rows as $r) {
                    $r->department_code = $r->department_code ?: $r->e_department;
                    $r->company_code = $r->company_code ?: $r->e_company;
                    $r->physical_location_code = $r->physical_location_code ?: $r->e_location;
                    $r->employee_type_code = $r->employee_type_code ?: $r->e_type;
                    // the lines of the payslip, from the totals of the result as the payslip shows them: a result imported from
                    // port 3100 keeps only some of its lines (no BPJS and no tax)
                    $totals = json_decode((string) $this->vault->open(SalaryVault::purpose('payroll_results.totals', $r->employee_id), $r->totals_encrypted), true) ?: [];
                    $ls = array_map(fn ($l) => [$l[0], $l[1], self::cents($l[2])], PayrollService::slip($runType[$r->run_id], $totals));
                    unset($r->totals_encrypted);
                    $split = isset($splits[$r->employee_id]) && $splits[$r->employee_id]
                        ? array_map(fn ($s) => [$s[0], $s[1], 'Allocation'], $splits[$r->employee_id])
                        : [[(string) $r->department_code, 100.0, 'Department']];
                    $each($r, $ls, $split);
                    $count++;
                }
            }, 'r.id', 'id');

        return ['runs' => $runs->all(), 'results' => $count];
    }

    /** The column of the labor cost report of a slip line, or null when it is no cost. */
    public static function column(array $items, string $item, string $kind): ?string
    {
        if ($kind === 'Employer' || ($kind === 'Income' && in_array($item, self::COMPANY_BPJS, true))) {
            return self::BPJS_COLUMN;
        }
        if ($kind !== 'Income') {
            return null;
        }

        return ($items[$item]['group'] ?? '') ?: 'Other';
    }

    /**
     * The journal lines of one result: [[account, cost center, debit cents, credit cents, item]].
     * An account '' means: not mapped.
     */
    public static function journal(object $r, array $lines, array $split, array $map): array
    {
        $out = [];
        $find = fn ($item) => $map[$item][(string) $r->employee_type_code] ?? $map[$item][''] ?? null;
        $percents = array_column($split, 1);
        $net = 0;
        foreach ($lines as [$item, $kind, $c]) {
            if ($kind === 'Income') {
                $net += $c;
            } elseif ($kind === 'Deduction' || $kind === 'Tax') {
                $net -= $c;
            }
            $m = $find($item);
            if (($m && ! $m->in_journal) || $c === 0 || ! in_array($kind, ['Income', 'Employer', 'Deduction', 'Tax'], true)) {
                continue;
            }
            if ($kind === 'Income' || $kind === 'Employer') {
                foreach (self::share($c, $percents) as $i => $part) {
                    $out[] = [(string) ($m->debit_account ?? ''), $split[$i][0], $part, 0, $item];
                }
            }
            if ($kind !== 'Income') {
                $out[] = [(string) ($m->credit_account ?? ''), '', 0, $c, $item];
            }
        }
        if ($net !== 0) {
            $m = $find(self::NET);
            $out[] = [(string) ($m->credit_account ?? ''), '', 0, $net, self::NET];
        }
        // skipped lines on one side only would leave a difference: it shows as not mapped, so the journal still balances
        $d = array_sum(array_column($out, 2)) - array_sum(array_column($out, 3));
        if ($d !== 0) {
            $out[] = ['', '', $d < 0 ? -$d : 0, $d > 0 ? $d : 0, 'DIFF'];
        }

        return $out;
    }
}
