<?php

namespace App\Services;

use App\Models\TrnMedicalModel;
use Carbon\Carbon;

/**
 * Data writes of the superior's decision on a medical claim, shared by GeneralController::trn_approved / trn_rejected (and later the
 * approval email link). The caller owns the transaction, the guards (RequestDecisionService::refusal), the notification and the
 * response. The HR stage does not go through here.
 */
class MedicalApprovalService
{
    public function approve(TrnMedicalModel $trn, string $actor): void
    {
        $trn->approved_superior_at = Carbon::now();
        $trn->approved_superior_by = $actor;
        $trn->updated_at = Carbon::now();
        $trn->updated_by = $actor;
        $trn->save();
    }

    /** Also gives the medical balance back and clears last_claim (Frame / Lens). Call inside a transaction. */
    public function reject(TrnMedicalModel $trn, string $actor, ?string $reason): void
    {
        $trn->rejected_superior_at = Carbon::now();
        $trn->rejected_superior_by = $actor;
        $trn->rejected_superior_reason = $reason;
        $trn->updated_at = Carbon::now();
        $trn->updated_by = $actor;
        $trn->save();

        app(MedicalSaldoService::class)->release($trn, $actor);
    }
}
