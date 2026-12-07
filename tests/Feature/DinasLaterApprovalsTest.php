<?php

namespace Tests\Feature;

use App\Models\GoldenTicketModel;
use App\Models\TrnDinasBookingCancellationModel;
use App\Models\TrnDinasCancellationModel;
use App\Models\TrnDinasNewModel;
use App\Services\DinasApprovalService;
use App\Services\DinasCancellationService;
use App\Services\DinasRefusal;
use App\Services\DinasRescheduleService;
use Illuminate\Support\Facades\DB;
use Tests\Support\DinasDatabaseTestCase;

// In-memory: on an Employee trip the first approval is B's superior; everything later is the requester's superior.
class DinasLaterApprovalsTest extends DinasDatabaseTestCase
{
    private function approvedTrip(string $requester = 'EMP'): TrnDinasNewModel
    {
        $trip = new TrnDinasNewModel();
        $trip->forceFill(['id' => 'TRIP-1', 'nik' => 'TRAVELLER', 'created_by' => $requester, 'approver_nik' => 'B_SUP', 'employee_travels' => 1,
            'revision' => 1, 'approved_at' => '2026-11-01 09:00:00', 'approved_final_at' => '2026-11-01 09:00:00'])->save();

        return $trip;
    }

    public function test_reapproval_goes_to_the_requesters_superior_whoever_edited(): void
    {
        $trip = $this->approvedTrip();

        (new DinasApprovalService())->reset_for_reapproval($trip, 'TRAVELLER');

        $this->assertSame('SUPERIOR', $trip->fresh()->approver_nik);
        $this->assertNull($trip->fresh()->approved_at);
        $this->assertSame(2, (int) $trip->fresh()->revision);
    }

    public function test_reapproval_is_refused_when_the_requester_has_no_superior(): void
    {
        $trip = $this->approvedTrip('NO_SUPERIOR');

        $this->expectException(DinasRefusal::class);
        (new DinasApprovalService())->reset_for_reapproval($trip, 'NO_SUPERIOR');
    }

    public function test_golden_ticket_reapproval_stays_automatic(): void
    {
        $trip = $this->approvedTrip();
        DB::table((new GoldenTicketModel())->getTable())->insert(['nik' => 'TRAVELLER', 'active' => 1, 'for_dinas' => 1]);

        (new DinasApprovalService())->reset_for_reapproval($trip, 'EMP');

        $this->assertSame('B_SUP', $trip->fresh()->approver_nik);
        $this->assertNotNull($trip->fresh()->approved_final_at);
    }

    public function test_reschedule_goes_to_the_requesters_superior_not_the_trip_approver(): void
    {
        [$row, $passenger, $round] = $this->bookedTransport();
        $row->forceFill(['departure_at' => '2027-01-01 09:00:00'])->save();
        $row->leg->dinas->forceFill(['employee_travels' => 1, 'approver_nik' => 'B_SUP'])->save();
        $passenger->forceFill(['issued_at' => '2026-11-05 10:00:00'])->save();

        $request = (new DinasRescheduleService())->request($row->fresh(), ['id_round' => $round->id, 'departure_at' => '2027-01-02 09:00:00', 'reason' => 'Meeting moved'], 'EMP');

        $this->assertSame('SUPERIOR', $request->approver_nik);
    }

    public function test_om_denial_is_the_answer_om_gave_not_the_requests_closed_with_it(): void
    {
        $cancellation = new TrnDinasCancellationModel();
        $cancellation->forceFill(['id_dinas' => 'TRIP-1', 'status' => 'om_denied', 'decided_reason' => 'Manager note'])->save();
        foreach (['The trip cancellation ended: Ticket is final', 'Ticket is final'] as $reason) {
            DB::table('trn_dinas_booking_cancellation')->insert(['id_round' => 1, 'id_cancellation' => $cancellation->id, 'status' => 'rejected', 'decided_by' => 'OM', 'decided_reason' => $reason]);
        }

        $denial = (new DinasCancellationService())->om_denial($cancellation);

        $this->assertInstanceOf(TrnDinasBookingCancellationModel::class, $denial);
        $this->assertSame('Ticket is final', $denial->decided_reason);
    }

    public function test_only_an_om_denied_cancellation_has_a_denial(): void
    {
        $cancellation = new TrnDinasCancellationModel();
        $cancellation->status = 'approved';

        $this->assertNull((new DinasCancellationService())->om_denial($cancellation));
        $this->assertNull((new DinasCancellationService())->om_denial(null));
    }
}
