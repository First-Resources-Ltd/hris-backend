<?php

namespace App\Services\Hris\Bridge;

use App\Services\Hris\EmployeeScope;
use App\Services\Hris\HrisTime;
use App\Services\Hris\PolicyService;
use App\Services\Hris\SalaryVault;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * The posted monthly salaries of HRIS fill the old payslip tables of the payroll database (trn_gaji_final with its lines in
 * trn_gaji_final_detail) that the ESS of the other team reads (the user, 05-12-2026). The salaries are encrypted in HRIS,
 * so they are copied, not shown through a view.
 * - One payslip per employee per month: the newest Posted result of a Salary payroll. The id of a payslip is the id of the
 *   HRIS result, the id of a line the id of the HRIS result line. A result that is unposted or posted again gets another id,
 *   so each run removes the payslips that are no longer posted and adds the new ones; a payslip that did not change is left
 *   as it is and not decrypted again.
 * - The month of a payslip (tanggal_periode) is the cut-off date of that month, as the old app saves it; trn_cutoff_period gets
 *   one row per month, from the first Salary payroll of HRIS to 12 months after today, with the cut-off day of the Payroll
 *   Policy (a joiner on or after the cut-off day is paid the next month, so the old date is one day before it).
 * - The totals are counted as the old app counts them when it posts, with the settings of the old salary components
 *   (Income or Deduction, take home pay, Upah / Non Upah / Insentif Kinerja). A line HRIS shows on the other side (a negative
 *   income) is saved negative. A component the old table does not have is added from the HRIS Salary Items; the old
 *   components are not changed.
 */
class LegacyPayslipSync extends LegacySync
{
    private const PAY_TYPES = ['Upah', 'Non Upah', 'Insentif Kinerja'];

    public function __construct(private SalaryVault $vault, private PolicyService $policies)
    {
    }

    /**
     * @param  bool  $fresh  every payslip is written again, for example after the way a column is filled has changed
     * @return array<string, ?int> rows per old table; for the payslips also how many were added and removed
     */
    public function run(bool $fresh = false): array
    {
        if (! config('hris_legacy.enabled')) {
            throw new RuntimeException('The old databases are off (HRIS_LEGACY).');
        }
        $this->now = HrisTime::now();
        $p = config('hris_legacy.payroll');
        $day = (int) $this->policies->value('pay', 'cutoff');
        $count = $this->write(["$p.trn_cutoff_period" => $this->cutoffs($day)]);

        $db = DB::connection(config('hris_legacy.connection'));
        $results = $this->posted();
        $have = $db->table("$p.trn_gaji_final")->pluck('nik', 'id')->mapWithKeys(fn ($nik, $id) => [(int) $id => (string) $nik])->all();
        $gone = array_keys(array_filter($have, fn (string $nik, int $id) => $fresh || ($results[$id]->employee_no ?? null) !== $nik, ARRAY_FILTER_USE_BOTH));
        $new = array_diff_key($results, array_diff_key($have, array_flip($gone)));
        $added = $this->components($db, $p);

        $db->statement('SET FOREIGN_KEY_CHECKS=0');
        try {
            $db->transaction(function () use ($db, $p, $gone, $new, $day) {
                foreach (array_chunk($gone, 500) as $ids) {
                    $db->table("$p.trn_gaji_final_detail")->whereIn('id_trn_gaji', $ids)->delete();
                    $db->table("$p.trn_gaji_final")->whereIn('id', $ids)->delete();
                }
                $components = $db->table("$p.mst_komponen_gaji")->get(['kode', 'iod', 'tipe_pembayaran', 'take_home_pay'])->keyBy(fn ($c) => mb_strtoupper((string) $c->kode))->all();
                $places = $this->places();
                foreach (array_chunk($new, 200, true) as $part) {
                    $this->copy($db, $p, $part, $components, $places, $day);
                }
            });
        } finally {
            $db->statement('SET FOREIGN_KEY_CHECKS=1');
        }

        return $count + ["$p.mst_komponen_gaji (added)" => $added, "$p.trn_gaji_final" => count($results), "$p.trn_gaji_final (added)" => count($new),
            "$p.trn_gaji_final (removed)" => count($gone)];
    }

    /** @return array<int, object> the newest Posted Salary result of each employee and month, by result id */
    private function posted(): array
    {
        $rows = DB::connection('hris')->table('payroll_results as r')->join('payroll_runs as p', 'p.id', '=', 'r.run_id')->join('employees as e', 'e.id', '=', 'r.employee_id')
            ->where('p.type', 'Salary')->where('r.status', 'Posted')->where('e.employee_no', 'not like', EmployeeScope::UNPOSTED.'%')->orderBy('r.id')
            ->get(['r.id', 'r.employee_id', 'p.period', 'r.company_code', 'r.physical_location_code', 'r.department_code', 'r.job_title_code', 'r.job_level_code',
                'r.employee_type_code', 'r.join_date', 'r.resign_date', 'r.posted_at', 'e.employee_no', 'e.join_date as employee_join',
                'e.physical_location_code as employee_location', 'e.department_code as employee_department']);
        $last = [];
        foreach ($rows as $r) {
            // the imported payroll history has no location and department: those of the employee now
            $r->physical_location_code ??= $r->employee_location;
            $r->department_code ??= $r->employee_department;
            $last[$r->employee_id.'|'.$r->period] = $r;
        }

        return collect($last)->keyBy(fn ($r) => (int) $r->id)->all();
    }

    /** @return array<int, array<string, mixed>> one row per month, from the first Salary payroll to 12 months after today */
    private function cutoffs(int $day): array
    {
        $first = DB::connection('hris')->table('payroll_runs')->where('type', 'Salary')->min('period');
        $last = date('Y-m', strtotime(substr($this->now, 0, 7).'-01 +12 months'));
        $rows = [];
        for ($m = $first ?: $last; $m <= $last; $m = date('Y-m', strtotime("$m-01 +1 month"))) {
            $rows[] = ['id' => (int) str_replace('-', '', $m), 'date' => $this->cutoff($m, $day)];
        }

        return $rows;
    }

    /** the old cut-off date of a month: the day before the cut-off day of the Payroll Policy */
    private function cutoff(string $month, int $day): string
    {
        return $month.'-'.sprintf('%02d', min((int) date('t', strtotime("$month-01")), max(1, $day - 1)));
    }

    /** Adds the HRIS Salary Items the old component table does not have. @return int how many were added */
    private function components(ConnectionInterface $db, string $p): int
    {
        $have = array_flip(array_map('mb_strtoupper', $db->table("$p.mst_komponen_gaji")->pluck('kode')->map(fn ($k) => (string) $k)->all()));
        $rows = [];
        foreach (DB::connection('hris')->table('master_records')->where('collection', '/komponen_gaji')->where('status', '!=', 'Deleted')->orderBy('id')
            ->get(['collection', 'record_key', 'name', 'status', 'data']) as $m) {
            $code = (string) $m->record_key;
            if ($code === '' || mb_strlen($code) > 5 || isset($have[mb_strtoupper($code)])) {
                continue;
            }
            $d = $this->vault->openJson(json_decode($m->data ?: '{}', true) ?: [], SalaryVault::purpose('master_records.data', $m->collection.'|'.$m->record_key));
            $rows[] = ['kode' => $code, 'nama' => mb_substr((string) ($m->name ?: $code), 0, 100), 'iod' => ($d['iod'] ?? '') === 'Deduction' ? 'Deduction' : 'Income',
                'tipe_pembayaran' => in_array($d['type'] ?? null, self::PAY_TYPES, true) ? $d['type'] : 'Upah', 'aktif' => $m->status === 'Active' ? 1 : 0,
                'created_at' => $this->now, 'updated_at' => $this->now];
            $have[mb_strtoupper($code)] = true;
        }
        $db->table("$p.mst_komponen_gaji")->insert($rows);

        return count($rows);
    }

    /** @return array{0: array<string, int>, 1: array<string, int>} the old ids of the company places and the org positions, as LegacySync gives them */
    private function places(): array
    {
        $detail = $positions = [];
        foreach (DB::connection('hris')->table('master_records')->whereIn('collection', ['/detail_perusahaan', '/trn_posisi'])->orderByDesc('id')->get(['id', 'collection', 'record_key', 'data']) as $r) {
            if ($r->collection === '/detail_perusahaan') {
                $detail[(string) $r->record_key] = (int) $r->id;

                continue;
            }
            $d = json_decode($r->data ?: '{}', true) ?: [];
            $positions[($d['kode_department'] ?? '').'|'.($d['kode_posisi'] ?? '')] = (int) $r->id;
            $positions['|'.($d['kode_posisi'] ?? '')] = (int) $r->id;
        }

        return [$detail, $positions];
    }

    /** Writes the payslips of some results with their lines and totals. */
    private function copy(ConnectionInterface $db, string $p, array $results, array $components, array $places, int $day): void
    {
        [$detail, $positions] = $places;
        $lines = DB::connection('hris')->table('payroll_result_lines')->whereIn('result_id', array_keys($results))->whereIn('kind', ['Income', 'Deduction', 'Tax', 'Employer'])
            ->orderBy('result_id')->orderBy('line_no')->get(['id', 'result_id', 'item_code', 'kind', 'amount_encrypted'])->groupBy('result_id');
        $heads = $rows = [];
        foreach ($results as $id => $r) {
            $purpose = SalaryVault::purpose('payroll_result_lines.amount', $r->employee_id);
            $sum = array_fill_keys(['in', 'out', 'in_thp', 'out_thp', 'in_upah', 'out_upah', 'in_nu', 'out_nu', 'in_ik', 'out_ik', 'in_non', 'out_non'], 0);
            foreach ($lines[$id] ?? [] as $l) {
                $code = (string) $l->item_code;
                $c = $components[mb_strtoupper($code)] ?? null;
                $amount = (int) round((float) $this->vault->open($purpose, $l->amount_encrypted));
                $out = in_array($l->kind, ['Deduction', 'Tax'], true);
                $deduction = $c ? $c->iod === 'Deduction' : $out;
                // a line on the other side of its component (a negative income) is negative, so the old totals stay right
                $upah = $out === $deduction ? $amount : -$amount;
                $rows[] = ['id' => (int) $l->id, 'id_trn_gaji' => $id, 'kode_komponen_gaji' => mb_substr($code, 0, 10), 'upah' => $upah, 'sk_gaji' => 0,
                    'created_at' => $this->now, 'updated_at' => $this->now];
                $side = $deduction ? 'out' : 'in';
                $sum[$side] += $upah;
                if ($c ? (int) $c->take_home_pay === 1 : $l->kind !== 'Employer') {
                    $sum[$side.'_thp'] += $upah;
                    $type = ['Upah' => 'upah', 'Non Upah' => 'nu', 'Insentif Kinerja' => 'ik'][$c->tipe_pembayaran ?? 'Upah'] ?? 'upah';
                    $sum[$side.'_'.$type] += $upah;
                } else {
                    $sum[$side.'_non'] += $upah;
                }
            }
            $heads[] = ['id' => $id, 'nik' => $r->employee_no, 'tanggal_posting' => $r->posted_at ? substr((string) $r->posted_at, 0, 10) : null,
                'tanggal_periode' => $this->cutoff($r->period, $day), 'tanggal_bergabung' => $r->join_date ?? $r->employee_join ?? '1900-01-01', 'tanggal_resign' => $r->resign_date,
                'id_detail_perusahaan' => $detail[$r->company_code.'|'.$r->physical_location_code] ?? 0,
                'id_trn_posisi' => $positions[$r->department_code.'|'.$r->job_title_code] ?? $positions['|'.$r->job_title_code] ?? 0,
                'kode_tingkat_jabatan' => mb_substr((string) $r->job_level_code, 0, 3), 'kode_tipe_karyawan' => mb_substr((string) $r->employee_type_code, 0, 5),
                'total_income' => $sum['in_thp'], 'total_deduction' => $sum['out_thp'], 'total_thp' => $sum['in_thp'] - $sum['out_thp'],
                'total_thp_upah' => $sum['in_upah'] - $sum['out_upah'], 'total_thp_non_upah' => $sum['in_nu'] - $sum['out_nu'], 'total_thp_ik' => $sum['in_ik'] - $sum['out_ik'],
                'total_non_thp' => $sum['in_non'] - $sum['out_non'], 'rapel' => 0, 'is_pph_21_final' => 0, 'created_at' => $this->now, 'updated_at' => $this->now];
        }
        $db->table("$p.trn_gaji_final")->insert($heads);
        foreach (array_chunk($rows, 500) as $chunk) {
            $db->table("$p.trn_gaji_final_detail")->insert($chunk);
        }
    }
}
