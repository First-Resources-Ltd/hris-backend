<?php

namespace App\Services;

use App\Models\TrnAttendanceModel;
use App\Models\TrnCutiModel;
use App\Models\TrnIzinModel;
use App\Models\TrnMedicalModel;
use Illuminate\Database\Eloquent\Model;
use App\Models\TrnDinasRescheduleRequestModel;
use App\Models\TrnDinasTransportModel;
use App\Models\TrnDinasHotelModel;

use App\Models\TrnApprovalEmailTokenModel;
use App\Models\TrnDinasCancellationModel;
use App\Models\TrnDinasNewModel;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Opens an approval email link (ApprovalEmailService issued it) and applies the decision as the token's approver. A refusal is
 * thrown as DinasRefusal with a message that is safe to show to the holder of the link. The token lives in hr_master and the trip
 * in ess_transaction, so they cannot share a transaction: claim() burns the token first, then decide() runs the trip transaction.
 */
class ApprovalLinkService
{

    /** The token row for the raw $token, or a refusal when it is unknown, used or expired. */
    public function open(string $token): TrnApprovalEmailTokenModel
    {
        $row = TrnApprovalEmailTokenModel::where('token_hash', TrnApprovalEmailTokenModel::hash_token($token))->first();
        if (! $row) {
            throw DinasRefusal::key('approval_link_invalid');
        }
        // Everything shown from here on (refusals, the result, the reject form) is in the approver's own language, as the email was.
        app()->setLocale((new ApprovalEmailService())->locale_of($row->approver_nik));
        if ($row->used_at) {
            throw DinasRefusal::key('approval_link_used');
        }
        if ($row->expires_at->isPast()) {
            throw DinasRefusal::key('approval_link_expired');
        }

        return $row;
    }

    /** Read-only: refuses when the request no longer waits for this approver at the revision the email was sent for. */
    public function precheck(TrnApprovalEmailTokenModel $row): void
    {
        if (in_array($row->request_type, ApprovalEmailService::REQUESTS, true) || $row->request_type === ApprovalEmailService::ATTENDANCE) {
            $this->precheck_request($row);

            return;
        }
        if ($row->request_type === ApprovalEmailService::DINAS_RESCHEDULE) {
            $request = TrnDinasRescheduleRequestModel::find($row->request_id);
            if (! $request || $request->status !== 'waiting_superior' || ! $request->pending_key || (int) $row->revision !== 1
                || $row->step !== 'reschedule' || $request->approver_nik !== $row->approver_nik || $request->created_by === $row->approver_nik) {
                throw DinasRefusal::key('approval_request_changed');
            }
            return;
        }
        if ($row->request_type === ApprovalEmailService::DINAS_CANCELLATION) {
            $request = TrnDinasCancellationModel::find($row->request_id);
            if (! $request || $request->status !== 'pending' || (int) $request->revision !== (int) $row->revision || $request->approver_nik !== $row->approver_nik) {
                throw DinasRefusal::key('approval_request_changed');
            }

            return;
        }
        $trip = TrnDinasNewModel::find($row->request_id);
        if (! $trip || (int) $trip->revision !== (int) $row->revision) {
            throw DinasRefusal::key('approval_request_changed');
        }
        if ($error = (new DinasSuperiorDecisionService())->refusal($trip, $row->approver_nik)) {
            throw $error;
        }
    }

    /** Burns the token (and its sibling button) with one atomic UPDATE; whoever updates the row wins. Records the caller's ip and user agent. */
    public function claim(TrnApprovalEmailTokenModel $row, Request $request): void
    {
        $now = Carbon::now();
        $won = TrnApprovalEmailTokenModel::where('id', $row->id)->whereNull('used_at')->where('expires_at', '>', $now)
            ->update(['used_at' => $now, 'used_ip' => $request->ip(), 'used_user_agent' => substr((string) $request->userAgent(), 0, 255)]);
        if ($won !== 1) {
            throw DinasRefusal::key('approval_link_used');
        }
        TrnApprovalEmailTokenModel::where('request_type', $row->request_type)->where('request_id', $row->request_id)->where('step', $row->step)
            ->where('revision', $row->revision)->where('approver_nik', $row->approver_nik)->whereNull('used_at')->update(['used_at' => $now]);
    }

    /** Applies the token's action as its approver, in one transaction on the trip's connection. Returns the message to show. */
    public function decide(TrnApprovalEmailTokenModel $row, ?string $reason): string
    {
        $approve = $row->action === 'approve';
        $reason = trim((string) $reason);
        if (! $approve && $reason === '') {
            throw DinasRefusal::key('approval_reject_reason_required');
        }

        if (in_array($row->request_type, ApprovalEmailService::REQUESTS, true) || $row->request_type === ApprovalEmailService::ATTENDANCE) {
            if ($row->step === 'cancellation') {
                return $this->decide_cancel_request($row, $approve, $reason);
            }
            if ($row->request_type === ApprovalEmailService::ATTENDANCE) {
                throw DinasRefusal::key('approval_request_changed');
            }
            $this->decide_request($row, $approve, $reason);

            return $this->done_message($row->request_type, $approve);
        }

        DB::connection('ess_transaction')->transaction(function () use ($row, $approve, $reason) {
            if ($row->request_type === ApprovalEmailService::DINAS_RESCHEDULE) {
                $this->decide_reschedule($row, $approve, $reason);
                return;
            }
            if ($row->request_type === ApprovalEmailService::DINAS_CANCELLATION) {
                $this->decide_cancellation($row, $approve, $reason);

                return;
            }
            $trip = $this->lock_trip($row->request_id);
            if ((int) $trip->revision !== (int) $row->revision) {
                throw DinasRefusal::key('approval_request_changed');
            }
            $service = new DinasSuperiorDecisionService();
            $approve ? $service->approve($trip, $row->approver_nik) : $service->reject($trip, $row->approver_nik, $reason);
        });

        return $this->done_message($row->request_type, $approve);
    }

    /** "The business trip has been approved." in the current (approver's) language. */
    private function done_message(string $request_type, bool $approve): string
    {
        return (string) __('email.approval.page.'.($approve ? 'done_approved' : 'done_rejected'), ['what' => __('email.approval.page.what.'.$request_type)]);
    }

    /**
     * Cuti / izin / medical: the request is read-checked against the token's step and approver (the same rules as trn_approved).
     * Returns the request, so decide_request can re-check it under a lock.
     *
     * @throws DinasRefusal|ApprovalRefusal
     */
    private function precheck_request(TrnApprovalEmailTokenModel $row, ?Model $trn = null): Model
    {
        $trn ??= (new RequestApprovalDescriber())->find($row->request_type, $row->request_id);
        if (! $trn) {
            throw DinasRefusal::key('approval_request_changed');
        }
        // The owner's request to cancel an approved cuti / izin: it must still wait for a decision (a link from an earlier request
        // that was decided meanwhile is refused) and the approver must be the owner's superior.
        if ($row->request_type === ApprovalEmailService::ATTENDANCE && $row->step !== 'cancellation') {
            throw DinasRefusal::key('approval_request_changed');
        }
        if ($row->step === 'cancellation') {
            if (! LeaveSaldoService::cancelPending($trn)) {
                throw DinasRefusal::key('approval_request_changed');
            }
            if (! (new RequestDecisionService())->is_superior_of($trn, $row->approver_nik)) {
                throw new ApprovalRefusal(__('domain.only_the_employee_s_leader_can_decide_this_cancellation_2474e3'), 403);
            }

            return $trn;
        }
        $expected_step = $row->request_type === ApprovalEmailService::CUTI && isset($trn->approved_at) && ! isset($trn->approved_final_at) ? 'final' : 'superior';
        if ($row->step !== $expected_step) {
            throw DinasRefusal::key('approval_request_changed');
        }
        if ($error = (new RequestDecisionService())->refusal($row->request_type, $trn, $row->approver_nik)) {
            throw $error;
        }

        return $trn;
    }

    /**
     * Applies the token's action to a cuti / izin / medical request as its approver. These tables are reached through the default
     * connection (the token's too), so one transaction covers them; the push to the owner goes out after it committed.
     */
    private function decide_request(TrnApprovalEmailTokenModel $row, bool $approve, string $reason): void
    {
        $classes = [ApprovalEmailService::CUTI => TrnCutiModel::class, ApprovalEmailService::IZIN => TrnIzinModel::class, ApprovalEmailService::MEDICAL => TrnMedicalModel::class];
        $type = $row->request_type;
        $nik = $row->approver_nik;

        /** @var array{0: Model, 1: array{final: bool, final_approver: ?string}|null} $done */
        $done = DB::transaction(function () use ($row, $approve, $reason, $classes, $type, $nik): array {
            $trn = $classes[$type]::where('id', $row->request_id)->lockForUpdate()->first();
            if (! $trn) {
                throw DinasRefusal::key('approval_request_changed');
            }
            $this->precheck_request($row, $trn);

            $plan = null;
            if (! $approve) {
                $type === ApprovalEmailService::MEDICAL ? app(MedicalApprovalService::class)->reject($trn, $nik, $reason) : app(LeaveApprovalService::class)->reject($trn, $nik, $reason);
            } elseif ($type === ApprovalEmailService::MEDICAL) {
                app(MedicalApprovalService::class)->approve($trn, $nik);
            } elseif ($type === ApprovalEmailService::IZIN) {
                // Same as the golden ticket path: the izin's own activity (one per request) goes into the attendance record.
                app(LeaveApprovalService::class)->approve_izin($trn, $nik, $trn->loadMissing('izin_detail')->izin_detail->first()?->kode_activity);
            } else {
                $plan = (new RequestDecisionService())->cuti_plan($trn, $nik);
                app(LeaveApprovalService::class)->approve_cuti($trn, $nik, $plan['final']);
            }

            return [$trn, $plan];
        });

        [$trn, $plan] = $done;
        $notify = app(TransactionNotificationService::class);
        if (! $approve) {
            $notify->rejected($type, $trn, $nik, $reason);
        } elseif ($plan !== null && ! $plan['final']) {
            $notify->approvedBySuperior($type, $trn, $nik, (string) $plan['final_approver']);
            (new ApprovalEmailService())->send_cuti_final((string) $trn->id);
        } else {
            $notify->approved($type, $trn, $nik);
        }
    }

    /**
     * Applies the token's action to the cancellation request of an approved cuti / izin / medical, with the same rules as the app
     * (LeaveCancellationService, MedicalCancellationService). The request is locked and re-checked first, so two superiors cannot
     * both decide it. Returns the message to show, in the approver's language.
     */
    private function decide_cancel_request(TrnApprovalEmailTokenModel $row, bool $approve, string $reason): string
    {
        $class = match ($row->request_type) {
            ApprovalEmailService::IZIN => TrnIzinModel::class,
            ApprovalEmailService::MEDICAL => TrnMedicalModel::class,
            ApprovalEmailService::ATTENDANCE => TrnAttendanceModel::class,
            default => TrnCutiModel::class,
        };

        return DB::transaction(function () use ($row, $approve, $reason, $class): string {
            $trn = $class::where('id', $row->request_id)->lockForUpdate()->first();
            if (! $trn) {
                throw DinasRefusal::key('approval_request_changed');
            }
            $this->precheck_request($row, $trn);

            $reason = $reason === '' ? null : $reason;

            return match ($row->request_type) {
                ApprovalEmailService::MEDICAL => app(MedicalCancellationService::class)->decide($trn, $row->approver_nik, $approve, $reason),
                ApprovalEmailService::ATTENDANCE => app(AttendanceCancellationService::class)->decide($trn, $row->approver_nik, $approve, $reason),
                default => app(LeaveCancellationService::class)->decide($row->request_type, $trn, $row->approver_nik, $approve, $reason),
            };
        });
    }

    private function decide_cancellation(TrnApprovalEmailTokenModel $row, bool $approve, string $reason): void
    {
        $reference = TrnDinasCancellationModel::find($row->request_id);
        if (! $reference) {
            throw DinasRefusal::key('approval_request_changed');
        }
        $trip = $this->lock_trip($reference->id_dinas);
        $request = TrnDinasCancellationModel::where('id', $reference->id)->lockForUpdate()->firstOrFail();
        if ($request->status !== 'pending' || (int) $request->revision !== (int) $row->revision || (int) $trip->revision !== (int) $row->revision) {
            throw DinasRefusal::key('approval_request_changed');
        }
        (new DinasCancellationService())->decide_trip($trip, $request, $trip->revision, $approve, $reason === '' ? null : $reason, $row->approver_nik);
    }

    // Same lock order as DinasRequestController::lock_trip (trip, then its booking parents), with the detail graph loaded.
    private function lock_trip(string $id): TrnDinasNewModel
    {
        $trip = TrnDinasNewModel::where('id', $id)->whereNull('kode_candidate')->lockForUpdate()->first();
        if (! $trip) {
            throw DinasRefusal::key('approval_request_changed');
        }
        (new DinasBookingRoundService())->lock_parents($trip);

        return $trip->load(DinasTripFormatter::DETAIL_WITH);
    }

    private function decide_reschedule(TrnApprovalEmailTokenModel $token, bool $approve, string $reason): void
    {
        $reference = TrnDinasRescheduleRequestModel::find($token->request_id);
        if (! $reference || (int) $token->revision !== 1 || $token->step !== 'reschedule') { throw DinasRefusal::key('approval_request_changed'); }
        $class = $reference->item_type === 'transport' ? TrnDinasTransportModel::class : TrnDinasHotelModel::class;
        [$booking, $trip] = (new DinasBookingRoundService())->lock_booking($class, $reference->item_id);
        if ($trip->canceled_at || $trip->rejected_at || $trip->finished_at) { throw DinasRefusal::key('approval_request_changed'); }
        (new DinasCancellationService())->refuse_if_cancellation_pending($trip);
        (new DinasBookingRoundService())->expected($booking, $reference->id_round);
        $request = TrnDinasRescheduleRequestModel::where('id', $reference->id)->lockForUpdate()->firstOrFail();
        (new DinasRescheduleService())->decide_superior($request, $approve, $reason, $token->approver_nik);
    }
}
