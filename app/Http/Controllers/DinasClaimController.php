<?php

namespace App\Http\Controllers;

use App\Models\TrnDinasChangeLogModel;
use App\Models\TrnDinasNewModel;
use App\Services\DinasBookingService;
use App\Services\DinasNotificationService;
use App\Services\DinasRefusal;
use Carbon\Carbon;
use Illuminate\Http\Request;

/** OM takes a trip so colleagues do not book it twice. Booking and issuing refuse everyone else while it is claimed. */
class DinasClaimController extends DinasOMController
{
    /**
     * Body: id_dinas, release (optional true), take_over (optional true, needs reason).
     * Take over replaces another OM's claim, for example when the claimer is away. It is logged and the previous claimer is told.
     */
    public function claim(Request $request): void
    {
        $nik = (string) $this->getNik($request->bearerToken());
        $this->answer_refusal(fn () => (new DinasBookingService())->refuse_unless_om($nik));
        $release = $request->input('release') === true;
        $take_over = $request->input('take_over') === true;
        $reason = $request->input('reason');
        if ($release && $take_over) {
            $this->jsonFalse(['message' => 'A claim cannot be released and taken over at once']);
        }
        if ($take_over && (! is_string($reason) || trim($reason) === '')) {
            $this->jsonFalse(['message' => 'A reason is required to take over a claim']);
        }
        $taken_from = null;
        $this->in_transaction(function () use ($request, $nik, $release, $take_over, $reason, &$taken_from): void {
            $trip = $this->lock_trip($request->input('id_dinas', ''));
            if ($release) {
                if ($trip->claimed_by !== null && $trip->claimed_by !== $nik) {
                    throw DinasRefusal::key('release_claim_claimer_only', [], data: ['claimed_by' => $trip->claimed_by]);
                }
                $trip->claimed_by = null;
                $trip->claimed_at = null;
            } elseif ($take_over) {
                if ($trip->claimed_by !== null && $trip->claimed_by !== $nik) {
                    $taken_from = $trip->claimed_by;
                    $this->log_take_over($trip, $taken_from, $nik, trim((string) $reason));
                }
                $trip->claimed_by = $nik;
                $trip->claimed_at = Carbon::now();
            } else {
                $trip->claimed_by = $nik;
                $trip->claimed_at = $trip->claimed_at ?? Carbon::now();
            }
            $trip->save();
            if ($taken_from !== null) {
                app(DinasNotificationService::class)->claim_taken_over($trip->id, $taken_from, $nik, (string) $trip->claimed_at);
            }
        }, 'Failed to update the claim');
        $this->jsonTrue(['message' => $release ? 'Dinas released' : ($taken_from !== null ? 'Dinas claim taken over' : 'Dinas claimed')]);
    }

    /** Written seen and not pending: OM did it, so it is neither an unseen requester change nor a reason to email OM. */
    private function log_take_over(TrnDinasNewModel $trip, string $from, string $by, string $reason): void
    {
        $now = Carbon::now();
        (new TrnDinasChangeLogModel())->forceFill(['id_dinas' => $trip->id, 'item_type' => 'trip', 'item_id' => null, 'action' => 'edit',
            'changes' => ['claimed_by' => ['old' => $from, 'new' => $by]], 'reason' => $reason, 'reapproval' => false,
            'notification_pending' => false, 'seen_by_om_at' => $now, 'seen_by_om_by' => $by,
            'created_at' => $now, 'created_by' => $by])->save();
    }
}
