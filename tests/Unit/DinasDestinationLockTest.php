<?php

namespace Tests\Unit;

use App\Http\Controllers\DinasEmployeeRequestEditController;
use App\Models\TrnDinasDestinationModel;
use App\Models\TrnDinasHotelModel;
use App\Models\TrnDinasNewModel;
use App\Models\TrnDinasTransportModel;
use App\Services\DinasRefusal;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use ReflectionMethod;
use Tests\TestCase;

// Edit or add a destination only before booking: built from in-memory models, no database.
class DinasDestinationLockTest extends TestCase
{
    private function row(string $class, array $state = []): TrnDinasTransportModel|TrnDinasHotelModel
    {
        /** @var TrnDinasTransportModel|TrnDinasHotelModel $row */
        $row = new $class();
        $row->forceFill(['booking_at' => $state['booking_at'] ?? null, 'canceled_at' => $state['canceled_at'] ?? null]);
        $row->setRelation('active_reschedule', ($state['reschedule'] ?? false) ? new $class() : null);
        $row->setRelation('passengers', new Collection(($state['issued'] ?? false) ? [(new \App\Models\TrnDinasTransportPassengerModel())->forceFill(['issued_at' => '2026-11-01'])] : []));

        return $row;
    }

    private function leg(int $id, int $seq, array $transports = [], array $hotels = [], ?string $canceled = null): TrnDinasDestinationModel
    {
        $leg = new TrnDinasDestinationModel();
        $leg->forceFill(['id' => $id, 'seq' => $seq, 'canceled_at' => $canceled]);
        $leg->setRelation('transports', new Collection($transports));
        $leg->setRelation('hotels', new Collection($hotels));

        return $leg;
    }

    private function trip(string $start_date, array $legs): TrnDinasNewModel
    {
        $trip = new TrnDinasNewModel();
        $trip->forceFill(['start_date' => $start_date]);
        $trip->setRelation('destinations', new Collection($legs));

        return $trip;
    }

    private function refusal(TrnDinasNewModel $trip, mixed $leg_id, bool $include_next): ?string
    {
        $method = new ReflectionMethod(DinasEmployeeRequestEditController::class, 'refuse_booked_destination');
        $method->setAccessible(true);
        try {
            $method->invoke(new DinasEmployeeRequestEditController(), $trip, $leg_id, $include_next);
        } catch (DinasRefusal $e) {
            return $e->getMessage();
        }

        return null;
    }

    private function future(): string
    {
        return Carbon::today()->addDays(5)->format('Y-m-d');
    }

    public function test_pending_rows_on_a_future_trip_can_be_edited(): void
    {
        $trip = $this->trip($this->future(), [
            $this->leg(1, 1, [$this->row(TrnDinasTransportModel::class)], [$this->row(TrnDinasHotelModel::class)]),
            $this->leg(2, 2),
        ]);

        $this->assertNull($this->refusal($trip, 1, true));
    }

    public function test_a_booked_row_on_the_destination_is_refused(): void
    {
        $trip = $this->trip($this->future(), [$this->leg(1, 1, [$this->row(TrnDinasTransportModel::class, ['booking_at' => '2026-11-01'])])]);

        $this->assertSame(__('domain.dinas_destination_locked_booked'), $this->refusal($trip, 1, true));
    }

    public function test_an_issued_row_or_a_row_in_reschedule_is_refused(): void
    {
        $issued = $this->trip($this->future(), [$this->leg(1, 1, [], [$this->row(TrnDinasHotelModel::class, ['issued' => true])])]);
        $reschedule = $this->trip($this->future(), [$this->leg(1, 1, [$this->row(TrnDinasTransportModel::class, ['reschedule' => true])])]);

        $this->assertSame(__('domain.dinas_destination_locked_booked'), $this->refusal($issued, 1, false));
        $this->assertSame(__('domain.dinas_destination_locked_booked'), $this->refusal($reschedule, 1, false));
    }

    public function test_a_canceled_booked_row_does_not_block(): void
    {
        $trip = $this->trip($this->future(), [$this->leg(1, 1, [$this->row(TrnDinasTransportModel::class, ['booking_at' => '2026-11-01', 'canceled_at' => '2026-11-02'])])]);

        $this->assertNull($this->refusal($trip, 1, true));
    }

    public function test_the_next_leg_counts_only_when_asked_for(): void
    {
        $trip = $this->trip($this->future(), [
            $this->leg(1, 1),
            $this->leg(2, 2, [$this->row(TrnDinasTransportModel::class, ['booking_at' => '2026-11-01'])]),
        ]);

        $this->assertSame(__('domain.dinas_destination_locked_booked'), $this->refusal($trip, 1, true));
        $this->assertNull($this->refusal($trip, 1, false));
    }

    public function test_a_canceled_next_leg_is_skipped(): void
    {
        $trip = $this->trip($this->future(), [
            $this->leg(1, 1),
            $this->leg(2, 2, [$this->row(TrnDinasTransportModel::class, ['booking_at' => '2026-11-01'])], [], '2026-11-02'),
            $this->leg(3, 3),
        ]);

        $this->assertNull($this->refusal($trip, 1, true));
    }

    public function test_a_trip_starting_today_or_earlier_is_refused(): void
    {
        $today = $this->trip(Carbon::today()->format('Y-m-d'), [$this->leg(1, 1)]);
        $past = $this->trip(Carbon::today()->subDay()->format('Y-m-d'), [$this->leg(1, 1)]);

        $this->assertSame(__('domain.dinas_destination_locked_trip_started'), $this->refusal($today, 1, true));
        $this->assertSame(__('domain.dinas_destination_locked_trip_started'), $this->refusal($past, null, false));
    }

    public function test_an_unknown_leg_is_left_to_the_caller(): void
    {
        $trip = $this->trip($this->future(), [$this->leg(1, 1, [$this->row(TrnDinasTransportModel::class, ['booking_at' => '2026-11-01'])])]);

        $this->assertNull($this->refusal($trip, 99, true));
        $this->assertNull($this->refusal($trip, null, false));
    }
}
