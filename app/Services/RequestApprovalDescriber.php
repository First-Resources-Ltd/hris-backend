<?php

namespace App\Services;

use App\Models\BiodataModel;
use App\Models\TrnAttendanceModel;
use App\Models\TrnCutiModel;
use App\Models\TrnIzinModel;
use App\Models\TrnMedicalModel;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * What the approval email and the reject page show for a cuti, izin or medical request (the types ApprovalEmailService::REQUESTS
 * names). Read-only. A cuti whose superior already approved it is described as the unpaid-leave approver's request.
 */
class RequestApprovalDescriber
{
    public function find(string $type, string $id): ?Model
    {
        return match ($type) {
            ApprovalEmailService::CUTI => TrnCutiModel::find($id),
            ApprovalEmailService::IZIN => TrnIzinModel::find($id),
            ApprovalEmailService::MEDICAL => TrnMedicalModel::find($id),
            ApprovalEmailService::ATTENDANCE => TrnAttendanceModel::find($id),
            default => null,
        };
    }

    /**
     * [subject, one-line body, details] of the request in $locale ('id' or 'en'), or null when it does not exist. With $step
     * 'cancellation' (cuti / izin / medical) it describes the owner's request to cancel the approved request.
     *
     * @return ?array{0: string, 1: string, 2: array<string, string>}
     */
    public function describe(string $type, string $id, string $locale = 'id', string $step = 'superior'): ?array
    {
        $trn = $this->find($type, $id);
        if (! $trn) {
            return null;
        }
        $owner = (string) (BiodataModel::where('nik', (string) $trn->nik)->value('nama') ?? '');
        $subject = fn (string $what): string => $this->text('needed', $locale, ['what' => $this->text('what.'.$what, $locale)]);

        // An attendance correction is only described for its cancellation.
        if ($type === ApprovalEmailService::ATTENDANCE) {
            $details = [
                $this->text('label.employee', $locale) => $owner,
                $this->text('label.date', $locale) => $this->range([substr((string) $trn->date, 0, 10)], $locale),
                $this->text('label.time', $locale) => substr((string) $trn->time_in, 0, 5).' - '.substr((string) $trn->time_out, 0, 5),
                $this->text('label.reason', $locale) => trim((string) $trn->deskripsi),
                $this->text('label.cancellation_reason', $locale) => trim((string) $trn->cancel_request_reason),
            ];

            return [$subject('attendance_cancellation'), $this->text('body.attendance_cancellation', $locale, ['owner' => $owner]), $this->clean($details)];
        }

        if ($type === ApprovalEmailService::MEDICAL) {
            $trn->loadMissing('medical_type');
            $details = [
                $this->text('label.employee', $locale) => $owner,
                $this->text('label.type', $locale) => (string) $trn->medical_type?->medical_type,
                $this->text('label.document_date', $locale) => $this->range([(string) $trn->tgl_dokumen], $locale),
                $this->text('label.diagnosis', $locale) => trim((string) $trn->diagnosa),
                $this->text('label.claim_total', $locale) => number_format((float) $trn->klaim_total, 0, ',', '.'),
            ];

            if ($step === 'cancellation') {
                $details[$this->text('label.cancellation_reason', $locale)] = trim((string) $trn->cancel_request_reason);

                return [$subject('medical_cancellation'), $this->text('body.medical_cancellation', $locale, ['owner' => $owner]), $this->clean($details)];
            }

            return [$subject('medical'), $this->text('body.medical', $locale, ['owner' => $owner]), $this->clean($details)];
        }

        $is_cuti = $type === ApprovalEmailService::CUTI;
        $detail_rows = $is_cuti ? $trn->loadMissing('cuti_detail.activity')->cuti_detail : $trn->loadMissing('izin_detail.activity')->izin_detail;
        $details = [
            $this->text('label.employee', $locale) => $owner,
            $this->text('label.type', $locale) => $detail_rows->pluck('activity.nama')->filter()->unique()->implode(', '),
            $this->text('label.date', $locale) => $this->range($detail_rows->pluck('date')->map(fn (mixed $date): string => (string) $date)->all(), $locale),
            $this->text('label.reason', $locale) => trim((string) $trn->reason),
        ];
        if ($step === 'cancellation') {
            $details[$this->text('label.cancellation_reason', $locale)] = trim((string) $trn->cancel_request_reason);

            return [$subject($type.'_cancellation'), $this->text('body.'.$type.'_cancellation', $locale, ['owner' => $owner]), $this->clean($details)];
        }
        if ($is_cuti && isset($trn->approved_at) && ! isset($trn->approved_final_at)) {
            return [$subject('cuti_final'), $this->text('body.cuti_final', $locale, ['owner' => $owner]), $this->clean($details)];
        }

        return [$subject($type), $this->text('body.'.$type, $locale, ['owner' => $owner]), $this->clean($details)];
    }

    /** A line of lang/{id,en}/email.php under 'approval', in $locale. */
    private function text(string $key, string $locale, array $replace = []): string
    {
        return (string) __('email.approval.'.$key, $replace, $locale);
    }

    /** "5 Nov 2026" / "5 Des 2026", "5 Nov 2026 - 7 Nov 2026" or, when the days are not consecutive, with the count: "(2 days)" / "(2 hari)". */
    private function range(array $dates, string $locale): string
    {
        $dates = array_values(array_unique(array_filter($dates, fn (string $date): bool => $date !== '' && ! str_starts_with($date, '0000-00-00'))));
        if (! $dates) {
            return '';
        }
        sort($dates);
        $first = Carbon::parse($dates[0])->locale($locale);
        $last = Carbon::parse(end($dates))->locale($locale);
        if ($first->isSameDay($last)) {
            return $first->translatedFormat('j M Y');
        }
        $consecutive = (int) $first->diffInDays($last) + 1 === count($dates);

        return $first->translatedFormat('j M Y').' - '.$last->translatedFormat('j M Y').($consecutive ? '' : ' ('.$this->text('days', $locale, ['count' => count($dates)]).')');
    }

    /**
     * @param array<string, string> $details
     * @return array<string, string>
     */
    private function clean(array $details): array
    {
        return array_filter($details, fn (string $value): bool => $value !== '');
    }
}
