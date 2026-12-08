<?php

namespace App\Services;

use App\Models\TrnDinasNewModel;

// What the manager is asked to approve again (Excel, 2026-11-10): when a trip comes back after a change, only the added, edited or
// removed items. ESS only, so there is no copy in api-hris. The entries come from trn_dinas_change_log, in the shape
// DinasChangeLogService::present() gives.
class DinasApprovalChangesService
{
    /**
     * Change-log entries of the revision waiting for the manager; empty for a first revision or a trip that is not waiting for the
     * manager. The log has no revision column, so these are the entries that sent the trip back for approval (reapproval = 1)
     * recorded after the last approval.
     *
     * @return array<int, array<string, mixed>>
     */
    public function for_trip(TrnDinasNewModel $trip): array
    {
        if ((int) $trip->revision <= 1 || $trip->status !== TrnDinasNewModel::STATUS_PENDING_SUPERIOR) {
            return [];
        }
        $since = $trip->approvals->where('action', 'approved')->max('created_at');
        $logs = $trip->changes()->where('reapproval', 1)
            ->when($since !== null, fn ($query) => $query->where('created_at', '>', $since))
            ->orderBy('id')->get();

        return (new DinasChangeLogService())->present($logs);
    }
}
