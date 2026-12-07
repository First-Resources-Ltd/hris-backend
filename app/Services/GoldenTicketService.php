<?php

// Keep in sync with api-employee-self-service/app/Services/GoldenTicketService.php

namespace App\Services;

use App\Models\GoldenTicketModel;
use App\Models\TrnDinasNewModel;
use Carbon\Carbon;
use InvalidArgumentException;

class GoldenTicketService
{
    /** Request types a ticket can cover, each with its own flag column in mst_golden_ticket. */
    public const TYPES = ['dinas' => 'for_dinas', 'leave' => 'for_leave', 'medical' => 'for_medical'];

    /** True when $nik holds an active ticket whose flag for $type ('dinas', 'leave' or 'medical') is on. */
    public function has_ticket(string $nik, string $type): bool
    {
        $column = self::TYPES[$type] ?? throw new InvalidArgumentException('Unknown golden ticket type');

        return $nik !== '' && GoldenTicketModel::where('nik', $nik)->where('active', 1)->where($column, 1)->exists();
    }

    // Caller validates the full graph and owns the trip transaction and attendance synchronization.
    public function auto_approve(TrnDinasNewModel $trip, string $actor): bool
    {
        if (! $trip->nik || $trip->kode_candidate !== null || ! $this->has_ticket((string) $trip->nik, 'dinas')) {
            return false;
        }
        if ($trip->approved_final_at) {
            return true;
        }
        $now = Carbon::now();
        $trip->approved_at = $now;
        $trip->approved_by = $actor;
        $trip->approved_final_at = $now;
        $trip->approved_final_by = $actor;
        $trip->save();
        app(DinasApprovalService::class)->log($trip, 'superior', 'approved', $actor, 'Golden ticket exemption', true);
        app(DinasNotificationService::class)->approved((string) $trip->id, true);

        return true;
    }
}
