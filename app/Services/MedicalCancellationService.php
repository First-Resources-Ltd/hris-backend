<?php

namespace App\Services;

use App\Models\TrnMedicalModel;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\DB;

/**
 * The superior's decision on the cancellation request of an approved medical claim (MedicalController::cancel_medical records the
 * request). Shared by the app endpoints (GeneralController::trn_approved / trn_rejected) and the approval email link. It answers
 * with the message to show, or throws ApprovalRefusal. It never ends the process.
 *
 * Approve: the balance comes back and last_claim (Frame / Lens) is cleared (MedicalSaldoService::release), then canceled_* is
 * filled. Reject: cancel_rejected_*, the claim stays as it was (also when HR already approved it).
 */
class MedicalCancellationService
{
    /** @throws ApprovalRefusal */
    public function decide(TrnMedicalModel $trn, string $nik, bool $approve, ?string $reason = null): string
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

            app(TransactionNotificationService::class)->cancelRejected('medical', $trn, $nik, $reason);

            return __('domain.value_cancellation_rejected_it_stays_approved_409e33', ['arg1' => RequestDecisionService::LABELS['medical']]);
        }

        try {
            DB::beginTransaction();

            app(MedicalSaldoService::class)->release($trn, $nik);

            $trn->cancel_approved_at = Carbon::now();
            $trn->cancel_approved_by = $nik;
            $trn->canceled_at = Carbon::now();
            $trn->canceled_by = $trn->cancel_requested_by;
            $trn->canceled_reason = $trn->cancel_request_reason;
            $trn->updated_at = Carbon::now();
            $trn->updated_by = $nik;
            $trn->save();

            DB::commit();
        } catch (Exception $e) {
            DB::rollBack();
            throw new ApprovalRefusal(__('domain.error_approving_cancellation_0b0799'));
        }

        app(TransactionNotificationService::class)->cancelApproved('medical', $trn, $nik);

        return __('domain.value_cancellation_approved_e119eb', ['arg1' => RequestDecisionService::LABELS['medical']]);
    }
}
