<?php

namespace Tests\Feature;

use App\Models\TrnDinasNewModel;
use App\Models\TrnDinasRescheduleRequestModel;
use App\Services\DinasListQueryService;
use App\Services\DinasTripFormatter;
use ReflectionMethod;
use Tests\Support\DinasDatabaseTestCase;

// In-memory: the badges the app shows on a trip (Excel, 2026-11-06). badges() is private, so the test calls it by reflection.
class DinasTripBadgesTest extends DinasDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // with_counts also counts hotels and unseen changes.
        $this->table('trn_dinas_hotel', ['id_destination', 'booking_at', 'canceled_at']);
        $this->table('trn_dinas_hotel_passenger', ['id_hotel', 'id_passenger', 'issued_at']);
        $this->table('trn_dinas_change_log', ['id_dinas', 'seen_by_om_at']);
    }

    /** @return array<int, string> */
    private function badges(TrnDinasNewModel $trip): array
    {
        $method = new ReflectionMethod(DinasTripFormatter::class, 'badges');

        return $method->invoke(new DinasTripFormatter(), $trip);
    }

    /** The trip as the mobile list loads it: with the counts. */
    private function from_list(string $status): TrnDinasNewModel
    {
        $this->set_status($status);

        return (new DinasListQueryService())->with_counts(TrnDinasNewModel::query())->find('TEST-TRIP');
    }

    /** The trip as the detail loads it: with the rows. Only the relations the badges read, not the whole DETAIL_WITH. */
    private function from_detail(string $status): TrnDinasNewModel
    {
        $this->set_status($status);

        return TrnDinasNewModel::with(['destinations.transports.rejected_reschedule', 'destinations.hotels.rejected_reschedule'])->find('TEST-TRIP');
    }

    /** status is computed from these timestamps, not stored. */
    private function set_status(string $status): void
    {
        $none = ['approved_at' => null, 'approved_final_at' => null, 'finished_at' => null, 'rejected_at' => null, 'canceled_at' => null];
        $now = '2026-11-06 10:00:00';
        $set = match ($status) {
            TrnDinasNewModel::STATUS_PENDING_SUPERIOR => [],
            TrnDinasNewModel::STATUS_PENDING_OM => ['approved_at' => $now],
            TrnDinasNewModel::STATUS_APPROVED => ['approved_at' => $now, 'approved_final_at' => $now],
            TrnDinasNewModel::STATUS_FINISHED => ['approved_at' => $now, 'approved_final_at' => $now, 'finished_at' => $now],
            TrnDinasNewModel::STATUS_REJECTED => ['rejected_at' => $now],
            TrnDinasNewModel::STATUS_CANCELED => ['approved_final_at' => $now, 'canceled_at' => $now],
        };
        TrnDinasNewModel::where('id', 'TEST-TRIP')->update($set + $none);
    }

    private function reject_reschedule_of(int $itemId): void
    {
        (new TrnDinasRescheduleRequestModel())->forceFill(['id_dinas' => 'TEST-TRIP', 'item_type' => 'transport', 'item_id' => $itemId, 'status' => 'rejected'])->save();
    }

    public function test_pending_trips_show_pending(): void
    {
        $this->bookedTransport();

        foreach ([TrnDinasNewModel::STATUS_PENDING_SUPERIOR, TrnDinasNewModel::STATUS_PENDING_OM] as $status) {
            $this->assertSame(['Pending'], $this->badges($this->from_list($status)));
        }
    }

    public function test_finished_and_rejected_trips_show_their_own_badge(): void
    {
        $this->bookedTransport();

        $this->assertSame(['Finished'], $this->badges($this->from_list(TrnDinasNewModel::STATUS_FINISHED)));
        $this->assertSame(['Rejected'], $this->badges($this->from_list(TrnDinasNewModel::STATUS_REJECTED)));
    }

    public function test_an_approved_trip_shows_trip_approved(): void
    {
        $this->bookedTransport();

        $this->assertSame(['Trip Approved'], $this->badges($this->from_list(TrnDinasNewModel::STATUS_APPROVED)));
        $this->assertSame(['Trip Approved'], $this->badges($this->from_detail(TrnDinasNewModel::STATUS_APPROVED)));
    }

    public function test_a_rejected_reschedule_adds_its_badge_in_the_list_and_the_detail(): void
    {
        [$row] = $this->bookedTransport();
        $this->reject_reschedule_of($row->id);

        $this->assertSame(['Trip Approved', 'Reschedule Rejected'], $this->badges($this->from_list(TrnDinasNewModel::STATUS_APPROVED)));
        $this->assertSame(['Trip Approved', 'Reschedule Rejected'], $this->badges($this->from_detail(TrnDinasNewModel::STATUS_APPROVED)));
    }

    public function test_a_canceled_item_does_not_count(): void
    {
        [$row] = $this->bookedTransport();
        $this->reject_reschedule_of($row->id);
        $row->forceFill(['canceled_at' => '2026-11-06 10:00:00'])->save();

        $this->assertSame(['Trip Approved'], $this->badges($this->from_list(TrnDinasNewModel::STATUS_APPROVED)));
        $this->assertSame(['Trip Approved'], $this->badges($this->from_detail(TrnDinasNewModel::STATUS_APPROVED)));
    }

    public function test_a_reschedule_that_was_not_rejected_by_the_superior_does_not_count(): void
    {
        [$row] = $this->bookedTransport();
        (new TrnDinasRescheduleRequestModel())->forceFill(['id_dinas' => 'TEST-TRIP', 'item_type' => 'transport', 'item_id' => $row->id, 'status' => 'unavailable'])->save();

        $this->assertSame(['Trip Approved'], $this->badges($this->from_list(TrnDinasNewModel::STATUS_APPROVED)));
    }

    public function test_a_canceled_trip_shows_canceled_only_even_with_a_rejected_reschedule(): void
    {
        [$row] = $this->bookedTransport();
        $this->reject_reschedule_of($row->id);

        $this->assertSame(['Canceled'], $this->badges($this->from_list(TrnDinasNewModel::STATUS_CANCELED)));
    }
}
