<?php

namespace Tests\Unit;

use App\Models\TrnDinasBookingRoundModel;
use App\Models\TrnDinasNewModel;
use App\Services\DinasBookingRoundService;
use Carbon\Carbon;
use Tests\TestCase;

// In-memory only: the models are never saved, so this test does not touch the database.
class DinasCandidateConfirmationTest extends TestCase
{
    private function round(): TrnDinasBookingRoundModel
    {
        $round = new TrnDinasBookingRoundModel();
        $round->confirmation_status = 'pending';

        return $round;
    }

    private function trip(?string $kode_candidate): TrnDinasNewModel
    {
        $trip = new TrnDinasNewModel();
        $trip->kode_candidate = $kode_candidate;

        return $trip;
    }

    public function test_candidate_trip_round_is_confirmed_by_the_booking_om(): void
    {
        $round = $this->round();
        $at = Carbon::parse('2026-11-20 10:00:00');

        (new DinasBookingRoundService())->confirm_for_candidate($round, $this->trip('CAN001'), '9900000001', $at);

        $this->assertSame('confirmed', $round->confirmation_status);
        $this->assertSame('9900000001', $round->confirmed_by);
        $this->assertSame($at, $round->confirmed_at);
        $this->assertNull($round->confirmation_note);
    }

    public function test_non_candidate_trip_round_stays_pending(): void
    {
        $round = $this->round();

        (new DinasBookingRoundService())->confirm_for_candidate($round, $this->trip(null), '9900000001');

        $this->assertSame('pending', $round->confirmation_status);
        $this->assertNull($round->confirmed_by);
        $this->assertNull($round->confirmed_at);
    }
}
