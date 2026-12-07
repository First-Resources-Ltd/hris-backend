<?php

namespace Tests\Unit;

use App\Models\TrnDinasCancellationModel;
use App\Models\TrnDinasNewModel;
use App\Models\TrnDinasRescheduleRequestModel;
use App\Models\TrnDinasTransportModel;
use App\Services\DinasListQueryService;
use App\Services\DinasTripFormatter;
use Illuminate\Database\Eloquent\Collection;
use ReflectionMethod;
use Tests\TestCase;

/**
 * The list summaries and flags of DinasTripFormatter, with models and relations set in memory (no database).
 * The chip counts and the reschedule_to_process queue are SQL and are not covered here.
 */
class DinasListSummaryTest extends TestCase
{
    private function formatter(string $method, mixed ...$args): mixed
    {
        $reflection = new ReflectionMethod(DinasTripFormatter::class, $method);

        return $reflection->invoke(new DinasTripFormatter(), ...$args);
    }

    /** An unbooked row, so its state needs no other relation. A null status means "no open reschedule". */
    private function transport(?string $reschedule_status, bool $load_reschedule = true, ?string $canceled_at = null): TrnDinasTransportModel
    {
        $row = new TrnDinasTransportModel();
        $row->forceFill(['canceled_at' => $canceled_at]);
        $row->setRelation('current_round', null);
        if ($load_reschedule) {
            $row->setRelation('active_reschedule', $reschedule_status === null ? null : (new TrnDinasRescheduleRequestModel())->forceFill(['status' => $reschedule_status]));
        }

        return $row;
    }

    private function trip(array $transports): TrnDinasNewModel
    {
        $trip = new TrnDinasNewModel();
        $trip->setRelation('transports', new Collection($transports));

        return $trip;
    }

    public function test_reschedule_open_counts_by_who_holds_the_next_step(): void
    {
        $trip = $this->trip([
            $this->transport('waiting_superior'),
            $this->transport('waiting_om'), $this->transport('booking'), $this->transport('issuing'),
            $this->transport('waiting_confirmation'),
            $this->transport(null),
            $this->transport('waiting_om', true, '2026-11-10 10:00:00'),
        ]);

        $summary = $this->formatter('side_summary', $trip, 'transports');

        $this->assertSame(['waiting_superior' => 1, 'waiting_om' => 3, 'waiting_acceptance' => 1], $summary['reschedule_open']);
    }

    public function test_reschedule_open_is_zero_when_nothing_is_open(): void
    {
        $summary = $this->formatter('side_summary', $this->trip([$this->transport(null)]), 'transports');

        $this->assertSame(['waiting_superior' => 0, 'waiting_om' => 0, 'waiting_acceptance' => 0], $summary['reschedule_open']);
    }

    public function test_reschedule_open_is_null_when_the_relation_was_not_loaded(): void
    {
        $summary = $this->formatter('side_summary', $this->trip([$this->transport(null, false)]), 'transports');

        $this->assertNull($summary['reschedule_open']);
    }

    public function test_the_summary_is_null_when_the_rows_were_not_loaded(): void
    {
        $this->assertNull($this->formatter('side_summary', new TrnDinasNewModel(), 'transports'));
    }

    public function test_cancellation_pending_follows_the_loaded_relation(): void
    {
        $trip = new TrnDinasNewModel();
        $this->assertFalse($this->formatter('cancellation_pending', $trip));

        $trip->setRelation('pending_cancellation', null);
        $this->assertFalse($this->formatter('cancellation_pending', $trip));

        $trip->setRelation('pending_cancellation', new TrnDinasCancellationModel());
        $this->assertTrue($this->formatter('cancellation_pending', $trip));
    }

    public function test_a_canceled_trip_keeps_its_chips_from_the_kept_counts(): void
    {
        $trip = new TrnDinasNewModel();
        $trip->forceFill(['canceled_at' => '2026-11-10 22:00:00', 'active_transport_count' => 0, 'active_hotel_count' => 0,
            'kept_transport_count' => 1, 'kept_hotel_count' => 0]);

        $this->assertTrue($this->formatter('has_side', $trip, 'transport'));
        $this->assertFalse($this->formatter('has_side', $trip, 'hotel'));
    }

    public function test_a_trip_that_is_not_canceled_reads_the_active_counts(): void
    {
        $trip = new TrnDinasNewModel();
        $trip->forceFill(['active_transport_count' => 0, 'active_hotel_count' => 2,
            'kept_transport_count' => 1, 'kept_hotel_count' => 2]);

        $this->assertFalse($this->formatter('has_side', $trip, 'transport'));
        $this->assertTrue($this->formatter('has_side', $trip, 'hotel'));
    }

    public function test_the_list_loads_the_open_reschedule_of_every_row(): void
    {
        $this->assertContains('transports.active_reschedule', DinasTripFormatter::LIST_BOOKING_WITH);
        $this->assertContains('hotels.active_reschedule', DinasTripFormatter::LIST_BOOKING_WITH);
        $this->assertContains('pending_cancellation', DinasTripFormatter::LIST_WITH);
    }

    public function test_reschedule_to_process_is_an_om_queue(): void
    {
        $this->assertContains('reschedule_to_process', DinasListQueryService::QUEUES);
    }
}
