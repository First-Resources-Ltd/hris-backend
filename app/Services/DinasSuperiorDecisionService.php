<?php

// Keep in sync with api-employee-self-service/app/Services/DinasSuperiorDecisionService.php

namespace App\Services;

use App\Models\TrnDinasNewModel;
use Carbon\Carbon;

// Step 1 (superior) approve / reject of the new dinas flow (rule A2). Call inside a transaction on the trip's connection, with
// the trip locked. A refusal is thrown as DinasRefusal. The caller supplies the approver nik (bearer token or email token).
class DinasSuperiorDecisionService
{
    // Why $nik cannot decide on $trip now, or null when they can.
    public function refusal(TrnDinasNewModel $trip, string $nik): ?DinasRefusal
    {
        if ($trip->pending_cancellation) {
            return DinasRefusal::key('cancellation_pending');
        }
        if ($trip->approver_nik !== $nik) {
            return DinasRefusal::key('approve_superior_only');
        }
        if ($trip->canceled_at || $trip->rejected_at) {
            return DinasRefusal::key($trip->canceled_at ? 'trip_canceled' : 'trip_rejected');
        }

        return $trip->approved_at ? DinasRefusal::key('trip_already_approved') : null;
    }

    // Superior approval is final for the trip.
    public function approve(TrnDinasNewModel $trip, string $nik): void
    {
        $reapproval = $trip->ever_approved_final;
        $this->guard($trip, $nik);
        $trip->approved_at = Carbon::now();
        $trip->approved_by = $nik;
        $trip->approved_final_at = $trip->approved_at;
        $trip->approved_final_by = $nik;
        $trip->save();
        (new DinasApprovalService())->log($trip, 'superior', 'approved', $nik);
        (new DinasActivitySync())->sync($trip, $nik);
        app(DinasNotificationService::class)->approved($trip->id);
        if ($reapproval) {
            app(DinasNotificationService::class)->changed($trip->id);
        }
    }

    // Final, also in a re-approval round (the whole trip is rejected).
    public function reject(TrnDinasNewModel $trip, string $nik, string $reason): void
    {
        $this->guard($trip, $nik);
        $trip->rejected_at = Carbon::now();
        $trip->rejected_by = $nik;
        $trip->rejected_reason = $reason;
        $trip->save();
        (new DinasApprovalService())->log($trip, 'superior', 'rejected', $nik, $reason);
        // A trip rejected in a re-approval round loses the activity of its earlier final approval.
        (new DinasActivitySync())->sync($trip, $nik);
        app(DinasNotificationService::class)->rejected($trip->id);
    }

    private function guard(TrnDinasNewModel $trip, string $nik): void
    {
        (new DinasCancellationService())->refuse_if_cancellation_pending($trip);
        if ($error = $this->refusal($trip, $nik)) {
            throw $error;
        }
        $trip->updated_at = Carbon::now();
        $trip->updated_by = $nik;
    }
}
