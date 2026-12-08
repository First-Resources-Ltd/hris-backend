<?php

namespace App\Services;

use App\Models\TrnActivityModel;
use App\Models\TrnAttendanceModel;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\DB;

/**
 * The superior's decision on the cancellation request of an approved attendance correction (AttendanceController::cancel_attendance
 * records the request). Shared by the app endpoints (GeneralController::trn_approved / trn_rejected) and the approval email link. It
 * answers with the message to show, or throws ApprovalRefusal. It never ends the process.
 *
 * Approve: refused once the salary of that month is posted (the same rule as approving the correction); otherwise canceled_* is
 * filled and the day's presence row in trn_activity that this correction wrote is removed. Reject: cancel_rejected_*, the attendance
 * stays as it was.
 */
class AttendanceCancellationService
{
    /** @throws ApprovalRefusal */
    public function decide(TrnAttendanceModel $trn, string $nik, bool $approve, ?string $reason = null): string
    {
        if (! app(RequestDecisionService::class)->is_superior_of($trn, $nik)) {
            throw new ApprovalRefusal(__('domain.only_the_employee_s_leader_can_decide_this_cancellation_2474e3'), 403);
        }

        if (! $approve) {
            $trn->cancel_rejected_at = Carbon::now();
            $trn->cancel_rejected_by = $nik;
            $trn->cancel_rejected_reason = $reason;
            $trn->updated_at = Carbon::now();
            $trn->updated_by = $nik;
            $trn->save();

            app(TransactionNotificationService::class)->cancelRejected('attendance', $trn, $nik, $reason);

            return __('domain.value_cancellation_rejected_it_stays_approved_409e33', ['arg1' => RequestDecisionService::LABELS['attendance']]);
        }

        if ((new AttendanceCorrectionService())->isPosted((string) $trn->nik, Carbon::parse($trn->date))) {
            throw new ApprovalRefusal(__('domain.attendance_cannot_be_canceled_payroll_posted'));
        }

        try {
            DB::beginTransaction();

            $trn->cancel_approved_at = Carbon::now();
            $trn->cancel_approved_by = $nik;
            $trn->canceled_at = Carbon::now();
            $trn->canceled_by = $trn->cancel_requested_by;
            $trn->canceled_reason = $trn->cancel_request_reason;
            $trn->updated_at = Carbon::now();
            $trn->updated_by = $nik;
            $trn->save();

            $this->remove_presence($trn);

            DB::commit();
        } catch (Exception $e) {
            DB::rollBack();
            throw new ApprovalRefusal(__('domain.error_approving_cancellation_0b0799'));
        }

        app(TransactionNotificationService::class)->cancelApproved('attendance', $trn, $nik);

        return __('domain.value_cancellation_approved_e119eb', ['arg1' => RequestDecisionService::LABELS['attendance']]);
    }

    /**
     * Approving the correction wrote the owner's presence row for that day (GeneralController::trn_approved). It is removed only
     * while it still shows this correction's times: a later door scan or another correction that changed it is left alone.
     */
    private function remove_presence(TrnAttendanceModel $trn): void
    {
        TrnActivityModel::with('activity')->where('nik', $trn->nik)->whereDate('date', $trn->date)
            ->whereHas('activity', fn ($query) => $query->where('kategori', 'kehadiran')->where(fn ($kind) => $kind->where('is_present', 1)->orWhere('is_late', 1)))
            ->get()
            ->filter(fn (TrnActivityModel $row): bool => substr((string) $row->time_in, 0, 5) === substr((string) $trn->time_in, 0, 5) && substr((string) $row->time_out, 0, 5) === substr((string) $trn->time_out, 0, 5))
            ->each(fn (TrnActivityModel $row) => $row->delete());
    }
}
