<?php

namespace App\Services\Hris;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The rules of the lists of an employee (family, education, cards …). Used by Personal Data Center and New Employee. */
class EmployeeDetails
{
    public function __construct(private SensitiveData $sensitive)
    {
    }

    /**
     * The columns of employee_details for checked data. Employee 0 is a candidate who is not an employee yet.
     *
     * @param  ?array{number_encrypted:?string, number_hash:?string, number_last4:?string}  $keep  the number that stays when no new number was sent
     */
    public function columns(int $employee, ?int $rowId, string $section, array $data, array $old = [], ?array $keep = null): array
    {
        $s = config('hris_employee.sections')[$section];
        $get = fn (string $k) => isset($s[$k]) && ($data[$s[$k]] ?? '') !== '' ? $data[$s[$k]] : null;
        $from = $get('from');
        $to = $get('to');
        if ($from !== null && $to !== null && $to < $from) {
            throw ValidationException::withMessages([$s['to'] => ['The end date is before the start date.']]);
        }
        $cols = [];
        if (isset($s['number'])) {
            $cols = array_key_exists($s['number'], $data) ? $this->sealed('number', 'employee:'.$section, $data[$s['number']]) : ($keep ?? []);
            // the number itself is never kept in the data column
            unset($data[$s['number']], $old[$s['number']]);
            $hash = $cols['number_hash'] ?? null;
            if ($section === 'id_card' && $hash !== null && ! preg_match(config('hris_employee.shared_card'), $data['tipe'])) {
                $this->onlyOwner($employee, $data['tipe'], $hash);
            }
        }
        if ($employee > 0 && isset($s['single']) && ($data[$s['single'][0]] ?? '') === $s['single'][1]) {
            $this->onlyOne($employee, $rowId, $section, $s['single'][0], $s['single'][1]);
        }

        return $cols + ['name' => $get('name'), 'type_code' => $get('type'), 'date_from' => $from, 'date_to' => $to,
            'data' => json_encode(array_merge($old, $data), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)];
    }

    public function sealed(string $column, string $purpose, ?string $value): array
    {
        $s = $this->sensitive->seal($purpose, $value);

        return [$column.'_encrypted' => $s['encrypted'], $column.'_hash' => $s['hash'], $column.'_last4' => $s['last4']];
    }

    /**
     * The cards of an upload that are already active cards of an employee, as the keys of $cards. The same rule as
     * onlyOwner, read before saving so the upload check can show it. It does not say who has the number.
     *
     * @param  array<array{tipe?:string, no?:string}>  $cards
     */
    public function takenCards(array $cards): array
    {
        $want = [];
        foreach ($cards as $i => $c) {
            $t = trim((string) ($c['tipe'] ?? ''));
            $no = trim((string) ($c['no'] ?? ''));
            if ($t !== '' && $no !== '' && ! preg_match(config('hris_employee.shared_card'), $t)) {
                $want[$i] = [$this->sensitive->hash('employee:id_card', $no), mb_strtolower($t)];
            }
        }
        $out = ['taken' => [], 'active' => [], 'blocked' => []];
        if (! $want) {
            return $out;
        }
        $have = [];
        foreach (DB::connection('hris')->table('employee_details as d')->join('employees as e', 'e.id', '=', 'd.employee_id')->where('d.section', 'id_card')->where('d.is_active', true)
            ->whereIn('d.number_hash', array_values(array_unique(array_column($want, 0))))->get(['d.number_hash', 'd.type_code', 'e.employment_status']) as $x) {
            $k = $x->number_hash.'|'.mb_strtolower((string) $x->type_code);
            $have[$k] = ($have[$k] ?? false) || $x->employment_status === 'Active';
        }
        $black = $this->blacklist();
        foreach ($want as $i => $w) {
            if (in_array($w[0], $black, true)) {
                $out['blocked'][] = $i;
            }
            if (isset($have[$w[0].'|'.$w[1]])) {
                $out[$have[$w[0].'|'.$w[1]] ? 'active' : 'taken'][] = $i;
            }
        }

        return $out;
    }

    /**
     * A card number of a blacklisted candidate stops the save. A number of another employee does not: the user decided on
     * 02-12-2026 that it is only a warning (rehire, a commissioner in another company), shown by the upload check.
     */
    private function onlyOwner(int $employee, string $type, string $hash): void
    {
        if (in_array($hash, $this->blacklist(), true)) {
            throw ValidationException::withMessages(['no' => ['This number belongs to a blacklisted candidate.']]);
        }
    }

    /** @return string[] hashes of the identity numbers of blacklisted candidates */
    public function blacklist(): array
    {
        return array_values(array_filter(array_map(fn ($r) => trim((string) ($r->fields['id_number'] ?? '')) === '' ? null : $this->sensitive->hash('employee:id_card', (string) $r->fields['id_number']),
            array_filter(app(ModuleStore::class)->all('/recruitment_candidate_database'), fn ($r) => ($r->fields['pool'] ?? '') === 'Blacklist'))));
    }

    private function onlyOne(int $employee, ?int $rowId, string $section, string $field, string $value): void
    {
        $other = DB::connection('hris')->table('employee_details')->where('employee_id', $employee)->where('section', $section)->where('is_active', true)
            ->when($rowId, fn ($q) => $q->where('id', '<>', $rowId))->lockForUpdate()->get(['data'])
            ->contains(fn ($x) => (json_decode($x->data ?? '{}', true)[$field] ?? '') === $value);
        if ($other) {
            throw ValidationException::withMessages([$field => ['Another row already has this value. Change that row first.']]);
        }
    }
}
