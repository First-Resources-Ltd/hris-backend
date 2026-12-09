<?php

namespace App\Services\Hris\Transactions;

use App\Services\Hris\HrisTime;
use App\Services\Hris\PolicyService;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Personnel Change Notice. What a type may or must change is set in the PCN Type master; there are no rules per type in
 * the code. A proposed value that equals the current value means "no change". The cost center does not change.
 */
class MovementModule extends EmployeeModule
{
    /** field => [column of the employee, name] */
    private const FIELDS = [
        'after_company' => ['company_code', 'Company'],
        'after_location' => ['physical_location_code', 'Work Location'],
        // the payroll location may change with a PCN too (the user, 05-12-2026)
        'after_payroll_location' => ['payroll_location_code', 'Payroll Location'],
        'after_department' => ['department_code', 'Organization'],
        'after' => ['job_title_code', 'Job Title'],
        'after_level' => ['job_level_code', 'Job Level'],
        'after_type' => ['employee_type_code', 'Employment Type'],
    ];

    private const CONTRACT = ['kontrak_mulai', 'kontrak_bulan', 'kontrak_selesai'];

    public function prepare(array $data, ?object $employee = null): array
    {
        if (! $employee) {
            return $data;
        }
        $type = $this->type($data['tipe_pcn']);
        foreach (self::FIELDS as $field => [$column]) {
            if (mb_strtolower($data[$field]) === mb_strtolower((string) $employee->{$column})) {
                $data[$field] = '';
            }
        }
        $to = (string) ($type['r_to'] ?? '');
        if ($data['after_type'] === '' && $to !== '' && $to !== $employee->employee_type_code) {
            $data['after_type'] = $to;
        }
        // acting (a Promotion to the employment type Acting, the user, 03-12-2026): it starts on the effective date and lasts the
        // months that are given; the end is worked out
        $data['acting_selesai'] = $this->acting($data) && $this->months($data['acting_bulan'] ?? '') > 0 ? $this->end($data['tanggal_efektif'], $this->months($data['acting_bulan'])) : '';
        // contract extension (the user, 03-12-2026): the start is always the Effective Date;
        // the user gives the months, the end date, or both. Without months they come from the end date.
        if (($type['r_contract'] ?? '') === 'Yes') {
            $start = $this->contract(['kontrak_bulan' => '1'] + $data, $employee)[0];
            $data['kontrak_mulai'] = $start;
            if ($this->months($data['kontrak_bulan']) < 1 && $data['kontrak_selesai'] !== '') {
                for ($n = 1; $n <= 600; $n++) {
                    if ($this->end($start, $n) === $data['kontrak_selesai']) {
                        $data['kontrak_bulan'] = (string) $n;
                        break;
                    }
                }
            }
            if ($this->months($data['kontrak_bulan']) > 0 && $data['kontrak_selesai'] === '') {
                $data['kontrak_selesai'] = $this->end($start, $this->months($data['kontrak_bulan']));
            }
        }

        return $data;
    }

    public function problems(array $data, object $employee, ?int $id): array
    {
        $type = $this->type($data['tipe_pcn']);
        $name = $data['tipe_pcn'];
        $list = fn (string $k) => array_values(array_filter(array_map('trim', explode(',', (string) ($type[$k] ?? ''))), fn ($x) => $x !== ''));
        $to = (string) ($type['r_to'] ?? '');
        $extends = ($type['r_contract'] ?? '') === 'Yes';
        $required = $list('req_changes');
        $out = [];

        foreach ($required as $k) {
            if (isset(self::FIELDS[$k]) && $data[$k] === '') {
                $out[$k] = self::FIELDS[$k][1]." must change for $name.";
            }
        }
        if (! $required && ! $extends && $to === '' && ! array_filter(array_keys(self::FIELDS), fn ($k) => $data[$k] !== '')) {
            $out['after'] = 'Fill at least one proposed change.';
        }
        foreach ($list('r_nochange') as $k) {
            if (isset(self::FIELDS[$k]) && $data[$k] !== '') {
                $out[$k] = self::FIELDS[$k][1]." may not be changed by $name.";
            }
        }
        if ($data['tanggal_awal_lokasi_fisik'] < $data['tanggal_efektif']) {
            $out['tanggal_awal_lokasi_fisik'] = 'Must be on or after the Effective Date.';
        }

        // employment type
        $from = $list('r_from');
        if ($from && ! in_array($employee->employee_type_code, $from, true)) {
            $out['tipe_pcn'] = "$name is only for employees with the type ".implode(' / ', $from).'; this employee is '.$employee->employee_type_code.'.';
        }
        $allowed = $list('emp_types');
        if ($to !== '') {
            $allowed[] = $to;
        }
        if ($data['after_type'] !== '' && $allowed && ! in_array($data['after_type'], $allowed, true)) {
            $out['after_type'] = $data['after_type']." is not allowed for $name.";
        }

        // company
        $company = $type['r_company'] ?? '';
        if ($company === 'Must change' && $data['after_company'] === '') {
            $out['after_company'] = "$name needs another company.";
        } elseif ($company === 'No change' && $data['after_company'] !== '') {
            $out['after_company'] = "$name may not change the company.";
        }

        // the payroll location is a location of the company (Company Location); the work location may be any location of the data access
        if ($data['after_company'] !== '' || $data['after_payroll_location'] !== '') {
            $co = $data['after_company'] !== '' ? $data['after_company'] : (string) $employee->company_code;
            $pay = $data['after_payroll_location'] !== '' ? $data['after_payroll_location'] : (string) $employee->payroll_location_code;
            $places = DB::connection('hris')->table('master_records')->where('collection', '/detail_perusahaan')->where('status', 'Active')->get(['data'])
                ->map(fn ($m) => json_decode((string) $m->data, true) ?: [])->filter(fn ($m) => ($m['kode_perusahaan'] ?? '') === $co)->pluck('kode_lokasi')->all();
            if ($places && ! in_array($pay, $places, true)) {
                $out['after_payroll_location'] = $data['after_payroll_location'] !== '' ? 'This is not a location of the company (Company Location).'
                    : 'The current payroll location is not a location of the new company: choose its payroll location.';
            }
        }

        $level = $this->levelProblem($type, $data, $employee);
        if ($level !== null) {
            $out['after_level'] = "$name needs $level.";
        }

        if ($this->acting($data) && $this->months($data['acting_bulan'] ?? '') < 1) {
            $out['acting_bulan'] = 'Fill the acting period in months (it starts on the effective date).';
        } elseif (! $this->acting($data) && ($data['acting_bulan'] ?? '') !== '') {
            $out['acting_bulan'] = 'Only when the employment type becomes Acting.';
        }

        return $out + $this->contractProblems($extends, $name, $data, $employee);
    }

    /**
     * The organization after this PCN (company, work location, organization, job level), which must be in the data access of
     * the user; null when the PCN changes none of them.
     */
    public function target(array $data, object $employee): ?array
    {
        if (($data['after_company'] ?? '') === '' && ($data['after_location'] ?? '') === '' && ($data['after_department'] ?? '') === '' && ($data['after_level'] ?? '') === '') {
            return null;
        }
        $v = fn (string $f, string $col) => ($data[$f] ?? '') !== '' ? (string) $data[$f] : (string) $employee->{$col};

        return ['company' => $v('after_company', 'company_code'), 'location' => $v('after_location', 'physical_location_code'),
            'department' => $v('after_department', 'department_code'), 'job_level' => $v('after_level', 'job_level_code')];
    }

    /** PCN rules follow the PCN of an earlier date, so they are checked on approval (decision of the user, 03-12-2026). */
    public function checksOnApproval(): bool
    {
        return true;
    }

    public function savedProblems(array $data): array
    {
        $out = $data['tanggal_awal_lokasi_fisik'] !== '' && $data['tanggal_awal_lokasi_fisik'] < $data['tanggal_efektif'] ? ['tanggal_awal_lokasi_fisik' => 'Must be on or after the Effective Date.'] : [];
        // Policy PCN "Limitation PCN Effective Date": the effective date is on day 1 to N of its month (the user, 09-12-2026)
        $last = (int) $this->policy('pcn_lim_day');
        if ($this->policy('pcn_lim') === 'Yes' && $last > 0 && preg_match('/^\d{4}-\d\d-(\d\d)$/', $data['tanggal_efektif'], $m) && (int) $m[1] > $last) {
            $out['tanggal_efektif'] = "The policy allows an effective date from day 1 to day $last of a month.";
        }

        return $out;
    }

    public function notDue(array $data): ?string
    {
        return $this->notBefore($data['tanggal_efektif'], 'PCN');
    }

    /** Policy PCN "Not Allow to approve PCN that already past the effective date" (the user, 09-12-2026) */
    public function refusesApproval(array $data): ?string
    {
        return $this->policy('pcn_appr_past') === 'Yes' && $data['tanggal_efektif'] < HrisTime::today()
            ? 'The policy does not allow approving a PCN after its effective date ('.$data['tanggal_efektif'].'). Nothing was changed.' : null;
    }

    /** Policy PCN "Enable to change Effective Date when Posting PCN" (the user, 09-12-2026) */
    public function dateOnPost(): ?string
    {
        return $this->policy('pcn_post_date') === 'Yes' ? 'tanggal_efektif' : null;
    }

    private function policy(string $key): string
    {
        return (string) (app(PolicyService::class)->value('emp', $key) ?? '');
    }

    /**
     * The date from which the KPP or the BPJS TK registration of this PCN counts. When the payroll of the PCN month is already
     * processed for the employee, the Policy PCN says: the PCN effective date (the user then runs the PPh 21 final process) or
     * the first day of the next month (the user, 09-12-2026).
     */
    private function membershipDate(int $employee, string $kind, string $date): string
    {
        $setting = $kind === 'KPP' ? ($this->policy('pcn_kpp') ?: 'Postponed 1 month') : ($this->policy('pcn_bpjstk') ?: 'Same as PCN effective date');
        if ($setting !== 'Postponed 1 month') {
            return $date;
        }
        $processed = DB::connection('hris')->table('payroll_results as r')->join('payroll_runs as p', 'p.id', '=', 'r.run_id')
            ->where('r.employee_id', $employee)->where('p.type', 'Salary')->where('p.period', substr($date, 0, 7))->where('r.status', '<>', 'Replaced')->exists();

        return $processed ? (new DateTimeImmutable(substr($date, 0, 7).'-01'))->modify('+1 month')->format('Y-m-d') : $date;
    }

    public function post(object $row, array $data, object $employee, object $user): array
    {
        $values = [];
        foreach (self::FIELDS as $field => [$column]) {
            if ($data[$field] !== '') {
                $values[$column] = $data[$field];
            }
        }
        if ($data['after_level'] !== '') {
            $values['grade_code'] = DB::connection('hris')->table('master_records')->where('collection', '/golongan')
                ->where('record_key', $this->grade($data['after_level']))->value('record_key');
        }
        if ($data['after_type'] !== '') {
            // a type with a number of months starts a new contract; another type has no contract
            $months = (int) ($this->master('/tipe_karyawan', $data['after_type'])['bulan'] ?? 0);
            $values['contract_start'] = $months > 0 ? $data['tanggal_efektif'] : null;
            $values['contract_end'] = $months > 0 ? $this->end($data['tanggal_efektif'], $months) : null;
        }
        if ($data['kontrak_selesai'] !== '') {
            $values['contract_start'] = $data['kontrak_mulai'];
            $values['contract_end'] = $data['kontrak_selesai'];
        }
        $undo = $this->change($employee, $values, $user);
        if ($data['after_location'] !== '') {
            $this->location($row, $employee, $user, ['code' => $data['after_location'], 'effective_from' => $data['tanggal_awal_lokasi_fisik'], 'is_active' => true]);
        }
        // the KPP and the BPJS registrations follow the combination settings when the company, the location or the job level changes (the user, 05-12-2026)
        if ($data['after_company'] !== '' || $data['after_location'] !== '' || $data['after_level'] !== '') {
            $codes = Membership::resolve(['company' => (string) ($values['company_code'] ?? $employee->company_code),
                'location' => (string) ($values['physical_location_code'] ?? $employee->physical_location_code), 'level' => (string) ($values['job_level_code'] ?? $employee->job_level_code)]);
            $undo['records'] = [];
            foreach ($codes as $kind => $code) {
                $at = in_array($kind, ['KPP', 'BPJS_EMPLOYMENT'], true) ? $this->membershipDate((int) $employee->id, $kind, $data['tanggal_efektif']) : $data['tanggal_efektif'];
                array_push($undo['records'], ...Membership::apply($employee->id, [$kind => $code], $at, $row->id, $user));
            }
        }

        return $undo;
    }

    public function blocked(object $row, array $data): ?string
    {
        return $this->paid((int) $row->employee_id, $data['tanggal_efektif']);
    }

    public function unpost(object $row, array $data, array $undo, object $user): void
    {
        parent::unpost($row, $data, $undo, $user);
        Membership::undo($undo['records'] ?? [], $user);
        // the history of the work location stays, but does not count any more
        DB::connection('hris')->table('employee_assignments')->where('source_transaction_id', $row->id)->where('type', 'LOCATION')
            ->update(['is_active' => false, 'updated_at' => HrisTime::now(), 'updated_by' => $user->id]);
    }

    private function location(object $row, object $employee, object $user, array $values): void
    {
        $db = DB::connection('hris')->table('employee_assignments');
        $old = (clone $db)->where('source_transaction_id', $row->id)->where('type', 'LOCATION')->lockForUpdate()->first(['id', 'version']);
        if ($old) {
            (clone $db)->where('id', $old->id)->update($values + ['version' => $old->version + 1, 'updated_at' => HrisTime::now(), 'updated_by' => $user->id]);
        } else {
            $db->insert($values + ['employee_id' => $employee->id, 'type' => 'LOCATION', 'source_transaction_id' => $row->id, 'created_at' => HrisTime::now(), 'created_by' => $user->id]);
        }
    }

    private function levelProblem(array $type, array $data, object $employee): ?string
    {
        $old = (string) $employee->job_level_code;
        $new = $data['after_level'] !== '' ? $data['after_level'] : $old;
        $levels = DB::connection('hris')->table('master_records')->where('collection', '/tingkat_jabatan')->where('status', 'Active')->pluck('record_key')->all();
        // A1, A2 … B1: from low to high by code
        usort($levels, 'strnatcasecmp');
        $rank = fn (string $k) => ($i = array_search($k, $levels, true)) === false ? -1 : $i;
        [$g0, $g1, $r0, $r1] = [$this->grade($old), $this->grade($new), $rank($old), $rank($new)];
        [$ok, $need] = match ($type['r_level'] ?? '') {
            'Higher level' => [$r1 > $r0, 'a higher job level'],
            'Higher golongan' => [strcmp($g1, $g0) > 0, "a higher golongan (now $g0)"],
            'Lower level' => [$r1 < $r0 && $r1 >= 0, 'a lower job level'],
            'Lower golongan' => [strcmp($g1, $g0) < 0, "a lower golongan (now $g0)"],
            'No change' => [$new === $old, 'no change of the job level'],
            default => [true, ''],
        };
        if ($ok) {
            return null;
        }
        $acting = ($type['r_acting'] ?? '') === 'Yes';
        if ($acting && $data['after_type'] !== '') {
            $name = DB::connection('hris')->table('master_records')->where('collection', '/tipe_karyawan')->where('record_key', $data['after_type'])->value('name');
            if ($data['after_type'] === 'ACT' || stripos((string) $name, 'acting') !== false) {
                return null;
            }
        }

        return $need.($acting ? ', or a change to Acting' : '');
    }

    /** The PCN makes the employee Acting: the proposed employment type is Acting. */
    private function acting(array $data): bool
    {
        $type = (string) ($data['after_type'] ?? '');
        if ($type === '') {
            return false;
        }
        $name = DB::connection('hris')->table('master_records')->where('collection', '/tipe_karyawan')->where('record_key', $type)->value('name');

        return $type === 'ACT' || stripos((string) $name, 'acting') !== false;
    }

    private function contractProblems(bool $extends, string $name, array $data, object $employee): array
    {
        if (! $extends) {
            $filled = array_filter(self::CONTRACT, fn ($k) => $data[$k] !== '');

            return array_fill_keys($filled, "Only for a contract extension. Leave it empty for $name.");
        }
        if ($this->months($data['kontrak_bulan']) < 1) {
            return $data['kontrak_selesai'] !== ''
                ? ['kontrak_selesai' => 'The contract starts on '.$data['kontrak_mulai'].'; an extension of whole months ends on the day before the same date of a later month.']
                : ['kontrak_bulan' => 'Fill the extension in months, the contract end date, or both.'];
        }
        [$start, $end] = $this->contract($data, $employee);
        if ($data['kontrak_mulai'] !== $start) {
            return ['kontrak_mulai' => "The contract starts on $start ".'(the Effective Date)'.'.'];
        }

        return $data['kontrak_selesai'] !== $end ? ['kontrak_selesai' => "With {$data['kontrak_bulan']} month(s) the contract ends on $end."] : [];
    }

    /** @return array{0:string, 1:string} the first and the last day of the extension */
    private function contract(array $data, object $employee): array
    {
        // the contract starts on the Effective Date of the PCN (the user, 03-12-2026); with the Policy PCN "Set PCN Effective Date as
        // Contract Start Date" = No it starts on the day after the current contract (the user, 09-12-2026)
        $start = $data['tanggal_efektif'];
        if ($this->policy('pcn_contract_start') === 'No' && ($employee->contract_end ?? null)) {
            $start = (new DateTimeImmutable((string) $employee->contract_end))->modify('+1 day')->format('Y-m-d');
        }

        return [$start, $this->end($start, $this->months($data['kontrak_bulan']))];
    }

    private function end(string $start, int $months): string
    {
        return (new DateTimeImmutable($start))->modify("+$months months")->modify('-1 day')->format('Y-m-d');
    }

    private function months(string $value): int
    {
        return preg_match('/^[1-9]\d{0,2}$/', $value) && (int) $value <= 600 ? (int) $value : 0;
    }

    private function grade(string $level): string
    {
        return mb_strtoupper(mb_substr($level, 0, 1));
    }

    /** The settings of the type. The name is what a transaction keeps. */
    private function type(string $name): array
    {
        $data = DB::connection('hris')->table('master_records')->where('collection', '/pcn_type')->where('status', '!=', 'Deleted')->where('name', $name)
            ->orderByRaw("status = 'Active' DESC")->orderBy('id')->value('data');

        return $data === null ? [] : (json_decode($data, true) ?: []);
    }
}
