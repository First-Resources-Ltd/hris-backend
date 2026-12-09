<?php

namespace App\Services\Hris\Transactions;

use App\Services\Hris\HrisTime;
use App\Services\Hris\Offboarding;
use App\Services\Hris\Payroll\Rules;
use Illuminate\Support\Facades\DB;

/**
 * Termination: posting sets the effective date as the resign date. The employee stays Active (termination in progress) until
 * that date and becomes Inactive the day after (EmployeeStatus); a past effective date makes it Inactive at once (the user,
 * 05-12-2026: "resignnya tgl 31 Dec 2026, skrg hrsnya masih active").
 */
class TerminationModule extends EmployeeModule
{
    public function prepare(array $data, ?object $employee = null): array
    {
        $data['alasan_eksternal'] = $data['alasan_eksternal'] === '' ? $data['kode_terminasi'] : $data['alasan_eksternal'];
        if ($data['hitung_pesangon'] !== 'Yes') {
            $data['bayar_pesangon'] = '';
        }

        return $data;
    }

    public function problems(array $data, object $employee, ?int $id): array
    {
        if ($data['tanggal_efektif'] < $employee->join_date) {
            return ['tanggal_efektif' => 'The effective date is before the join date.'];
        }
        // Termination Policy › minimum resignation notice, for a reason of the category Voluntary (a resignation); before (QA,
        // 08-12-2026) only the browser checked it, and only for the example code RSG that the masters do not have
        $notice = (int) $this->policies->value('trm', 'notice');
        $applied = (string) ($data['tanggal_pengajuan'] ?? '');
        if ($id === null && $notice > 0 && $applied !== '' && Rules::days($applied, $data['tanggal_efektif']) < $notice) {
            $reason = json_decode((string) DB::connection('hris')->table('master_records')->where('collection', '/__terminasi')
                ->where('record_key', $data['kode_terminasi'])->where('status', '!=', 'Deleted')->value('data'), true) ?: [];
            if (($reason['kategori'] ?? '') === 'Voluntary') {
                return ['tanggal_efektif' => "A resignation needs $notice days notice between the Applied Date and the Effective Date (Termination Policy)."];
            }
        }

        return [];
    }

    public function post(object $row, array $data, object $employee, object $user): array
    {
        // the clearance sheet is made by this posting, so the policy setting "clearance complete before posting" is gone (the user, 04-12-2026)
        $left = $data['tanggal_efektif'] < HrisTime::today();
        $undo = $this->change($employee, ($left ? ['employment_status' => 'Inactive'] : []) + ['resign_date' => $data['tanggal_efektif'],
            'last_working_date' => ($data['tanggal_kerja_terakhir'] ?? '') ?: null, 'termination_code' => $data['kode_terminasi']], $user);
        // the clearance sheet and the exit interview of the termination setup (the user, 04-12-2026)
        app(Offboarding::class)->open($row, $data, $employee, $user);

        return $undo;
    }

    public function unpost(object $row, array $data, array $undo, object $user): void
    {
        parent::unpost($row, $data, $undo, $user);
        app(Offboarding::class)->cancel($row, $user);
    }

    public function blocked(object $row, array $data): ?string
    {
        if (DB::connection('hris')->table('payroll_results')->where('source_transaction_id', $row->id)->where('status', 'Posted')->sharedLock()->exists()) {
            return 'PPh21 Final is already processed. Cancel it in PPh21 Final first.';
        }

        return $this->paid((int) $row->employee_id, $data['tanggal_efektif']);
    }
}
