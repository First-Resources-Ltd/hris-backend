<?php

namespace Tests\Feature;

use App\Models\TrnDinasDestinationModel;
use App\Models\TrnDinasNewModel;
use App\Models\TrnDinasPassengerModel;
use App\Services\DinasRuleService;
use ReflectionMethod;
use Tests\TestCase;

class DinasCandidateRuleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'no_database', 'database.connections' => []]);
    }

    public function test_family_only_trip_has_a_live_recruitment_relative_and_intercity_transport(): void
    {
        $this->assertNull($this->check($this->trip(false)));
    }

    public function test_candidate_flag_must_match_the_actual_passengers(): void
    {
        $trip = $this->trip(false);
        $trip->candidate_travels = 1;
        $this->assertNotNull($this->check($trip));
        $trip = $this->trip(true);
        $trip->candidate_travels = 0;
        $this->assertNotNull($this->check($trip));
    }

    public function test_family_only_trip_cannot_use_an_unlinked_guest(): void
    {
        $trip = $this->trip(false);
        $trip->passengers->first()->id_candidate_family = null;
        $this->assertNotNull($this->check($trip));
    }

    public function test_family_only_trip_cannot_lose_its_last_intercity_transport(): void
    {
        $trip = $this->trip(false);
        $trip->destinations->first()->transports->first()->canceled_at = '2026-11-01';
        $this->assertNotNull($this->check($trip));
    }

    public function test_candidate_trip_still_requires_candidates_own_intercity_transport(): void
    {
        $trip = $this->trip(true);
        $this->assertNull($this->check($trip));
        $trip->destinations->first()->transports->first()->passengers = collect();
        $this->assertNotNull($this->check($trip));
    }

    private function check(TrnDinasNewModel $trip): ?string
    {
        return (new ReflectionMethod(DinasRuleService::class, 'check_candidate_trip'))->invoke(new DinasRuleService(), $trip);
    }

    private function trip(bool $candidate_travels): TrnDinasNewModel
    {
        $trip = new TrnDinasNewModel();
        $trip->forceFill(['kode_candidate' => 'CAND001', 'candidate_travels' => (int) $candidate_travels]);
        $passenger = new TrnDinasPassengerModel();
        $passenger->forceFill(['is_candidate' => (int) $candidate_travels, 'id_candidate_family' => $candidate_travels ? null : 31, 'canceled_at' => null]);
        $leg = new TrnDinasDestinationModel();
        $leg->setRelation('transports', collect([(object) [
            'canceled_at' => null,
            'transport_type' => (object) ['is_intercity' => 1],
            'passengers' => collect([(object) ['passenger' => $passenger]]),
        ]]));
        $trip->setRelation('route_type', (object) ['kode' => 'SINGLE']);
        $trip->setRelation('passengers', collect([$passenger]));
        $trip->setRelation('destinations', collect([$leg]));

        return $trip;
    }
}
