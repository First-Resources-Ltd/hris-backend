<?php

namespace Tests\Feature;

use App\Models\TrnCandidateModel;
use App\Models\TrnCandidateFamilyModel;
use App\Models\TrnDinasNewModel;
use App\Models\TrnDinasPassengerModel;
use App\Models\TrnDinasDestinationModel;
use App\Services\DinasCandidateService;
use App\Services\DinasRefusal;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use ReflectionMethod;
use Mockery;
use Tests\TestCase;

// In-memory model graphs only: these tests must never connect to the shared database.
class DinasCandidateTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'no_database', 'database.connections' => []]);
        Carbon::setTestNow('2026-11-04');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_passing_mcu_does_not_expire_after_thirty_days(): void
    {
        $this->assertNull($this->reason($this->candidate(), collect()));
    }

    public function test_candidate_cannot_travel_again_on_an_active_or_completed_request(): void
    {
        foreach ([null, '2026-10-01'] as $finished) {
            $trip = $this->trip(['finished_at' => $finished]);
            $this->assertNotNull($this->reason($this->candidate(), collect([$trip])));
        }
    }

    public function test_cancellation_or_rejection_releases_candidate_entitlement(): void
    {
        foreach (['canceled_at', 'rejected_at'] as $column) {
            $this->assertNull($this->reason($this->candidate(), collect([$this->trip([$column => '2026-10-01'])])));
        }
    }

    public function test_family_only_requests_do_not_consume_candidate_entitlement(): void
    {
        $this->assertNull($this->reason($this->candidate(), collect([$this->trip(['candidate_travels' => 0])])));
    }

    public function test_family_can_travel_after_candidate_has_travelled_and_received_nik(): void
    {
        $candidate = $this->candidate();
        $candidate->active = 0;
        $candidate->setRelation('onboarding', collect([(object) ['status' => 'posted']]));
        $this->assertNull($this->reason($candidate, collect([$this->trip()]), false));
        $this->assertNotNull($this->reason($candidate, collect([$this->trip()]), true));
    }

    public function test_latest_mcu_must_still_be_a_pass(): void
    {
        $candidate = $this->candidate();
        $candidate->setRelation('mcu', collect([(object) ['id' => 2, 'hasil' => 'unfit', 'tanggal' => '2026-11-01', 'recorded_at' => null]]));
        $this->assertNotNull($this->reason($candidate, collect()));
    }

    public function test_family_options_exclude_other_relations_and_keep_repeat_travellers_with_history(): void
    {
        $candidate = $this->candidate();
        $wife = $this->relative(31, 'HB04');
        $wife->setRelation('hubungan', (object) ['nama' => 'Istri']);
        $child = $this->relative(32, 'HB05');
        $child->setRelation('hubungan', (object) ['nama' => 'Anak']);
        $candidate->setRelation('family', collect([$wife, $child, $this->relative(33, 'HB01'), $this->relative(34, 'HB03', false)]));
        $assignment = new TrnDinasPassengerModel();
        $assignment->setDateFormat('Y-m-d H:i:s');
        $assignment->forceFill(['id' => 91, 'id_dinas' => 'DNS001', 'id_candidate_family' => 31, 'guest_name' => 'Name on ticket', 'created_at' => '2026-10-01 09:00:00']);
        $assignment->setRelation('dinas', $this->trip(['finished_at' => '2026-10-03', 'start_date' => '2026-10-01', 'end_date' => '2026-10-03']));
        $service = Mockery::mock(DinasCandidateService::class)->makePartial()->shouldAllowMockingProtectedMethods();
        $service->shouldReceive('family_assignments')->with('CAND001')->andReturn(collect([$assignment]));

        $options = $service->family_options($candidate);

        $this->assertSame([31, 32], array_column($options, 'id'));
        $this->assertSame('DNS001', $options[0]['dinas_history'][0]['id_dinas']);
        $this->assertSame('Name on ticket', $options[0]['dinas_history'][0]['nama']);
        $this->assertSame('Finished', $options[0]['dinas_history'][0]['status']);
        $this->assertSame([], $options[1]['dinas_history']);
    }

    public function test_family_history_keeps_canceled_requests_and_removed_passengers(): void
    {
        $candidate = $this->candidate();
        $relative = $this->relative(31, 'HB05');
        $relative->setRelation('hubungan', null);
        $candidate->setRelation('family', collect([$relative]));
        $assignment = new TrnDinasPassengerModel();
        $assignment->setDateFormat('Y-m-d H:i:s');
        $assignment->forceFill(['id' => 91, 'id_dinas' => 'DNS001', 'id_candidate_family' => 31, 'canceled_at' => '2026-10-01 12:00:00']);
        $assignment->setRelation('dinas', $this->trip(['canceled_at' => '2026-10-02 12:00:00']));
        $service = Mockery::mock(DinasCandidateService::class)->makePartial()->shouldAllowMockingProtectedMethods();
        $service->shouldReceive('family_assignments')->with('CAND001')->andReturn(collect([$assignment]));

        $history = $service->family_options($candidate)[0]['dinas_history'];

        $this->assertSame('Canceled', $history[0]['status']);
        $this->assertSame('2026-10-01 12:00:00', $history[0]['passenger_removed_at']);
    }

    public function test_relative_selection_rejects_parents_even_when_they_belong_to_candidate(): void
    {
        $service = $this->relative_service($this->relative(31, 'HB01'));
        $this->expectException(DinasRefusal::class);
        $service->fill_relative(new TrnDinasPassengerModel(), $this->trip(), 31);
    }

    public function test_selected_child_is_copied_from_recruitment_and_may_have_previous_trips(): void
    {
        $service = $this->relative_service($this->relative(31, 'HB05'));
        $passenger = new TrnDinasPassengerModel();
        $service->fill_relative($passenger, $this->trip(), 31);

        $this->assertSame(31, $passenger->id_candidate_family);
        $this->assertSame('Family 31', $passenger->guest_name);
        $this->assertSame('guest', $passenger->passenger_type);
    }

    public function test_missing_or_other_candidates_family_is_refused(): void
    {
        $service = $this->relative_service(null);
        $this->expectException(DinasRefusal::class);
        $service->fill_relative(new TrnDinasPassengerModel(), $this->trip(), 31);
    }

    public function test_finished_request_rejects_additions_but_has_no_deadline(): void
    {
        $service = Mockery::mock(DinasCandidateService::class)->makePartial()->shouldAllowMockingProtectedMethods();
        $service->shouldReceive('passed_mcu_of')->with('CAND001')->andReturn(true);
        $service->shouldReceive('candidate_of')->with('CAND001')->andReturn($this->candidate());
        $service->refuse_if_add_closed($this->trip());
        $detail = $service->with_candidate_detail([], $this->trip(['finished_at' => '2026-10-01']));
        $this->assertNull($detail['booking_closes_on']);
        $this->assertFalse($detail['can_add']);
        $this->expectException(DinasRefusal::class);
        $service->refuse_if_add_closed($this->trip(['finished_at' => '2026-10-01']));
    }

    public function test_family_only_dates_follow_family_transport_and_latest_checkout(): void
    {
        $trip = $this->trip(['candidate_travels' => 0, 'start_date' => '2026-01-01']);
        $leg = new class extends TrnDinasDestinationModel {
            public function save(array $options = []): bool { return true; }
        };
        $child = new TrnDinasPassengerModel();
        $child->forceFill(['is_candidate' => 0, 'id_candidate_family' => 31]);
        $leg->setRelation('transports', collect([(object) [
            'canceled_at' => null, 'departure_at' => '2026-12-05 08:00:00',
            'transport_type' => (object) ['is_intercity' => 1],
            'passengers' => collect([(object) ['passenger' => $child]]),
        ]]));
        $leg->setRelation('hotels', collect([(object) ['canceled_at' => null, 'check_out' => '2026-12-08']]));
        $trip->setRelation('destinations', collect([$leg]));

        (new DinasCandidateService())->sync_dates($trip);

        $this->assertSame('2026-12-05', $trip->start_date);
        $this->assertSame('2026-12-05', $leg->departure_date);
        $this->assertSame('2026-12-08', $trip->end_date);
    }

    private function relative_service(?TrnCandidateFamilyModel $relative): DinasCandidateService
    {
        $service = Mockery::mock(DinasCandidateService::class)->makePartial()->shouldAllowMockingProtectedMethods();
        $service->shouldReceive('relative_of')->with('CAND001', 31)->andReturn($relative);
        $service->shouldReceive('relative_on_trip')->with('DNS001', 31)->andReturn(false);

        return $service;
    }

    private function relative(int $id, string $relationship, bool $alive = true): TrnCandidateFamilyModel
    {
        $relative = new TrnCandidateFamilyModel();
        $relative->forceFill(['id' => $id, 'kode_candidate' => 'CAND001', 'kode_hubungan' => $relationship, 'masih_hidup' => (int) $alive, 'nama' => 'Family '.$id, 'jenis_kelamin' => 'P', 'tanggal_lahir' => '2020-01-01']);

        return $relative;
    }

    private function reason(TrnCandidateModel $candidate, Collection $trips, bool $travels = true): ?string
    {
        return (new ReflectionMethod(DinasCandidateService::class, 'reason'))->invoke(new DinasCandidateService(), $candidate, $trips, $travels);
    }

    private function candidate(): TrnCandidateModel
    {
        $candidate = new TrnCandidateModel();
        $candidate->forceFill(['kode' => 'CAND001', 'active' => 1, 'status_rekrutmen' => 'process']);
        $candidate->setRelation('mcu', collect([(object) ['id' => 1, 'hasil' => 'fit', 'tanggal' => '2026-01-01', 'recorded_at' => '2026-01-01']]));
        $candidate->setRelation('onboarding', collect());

        return $candidate;
    }

    private function trip(array $attributes = []): TrnDinasNewModel
    {
        $trip = new TrnDinasNewModel();
        $trip->forceFill($attributes + ['id' => 'DNS001', 'kode_candidate' => 'CAND001', 'candidate_travels' => 1, 'canceled_at' => null, 'rejected_at' => null]);

        return $trip;
    }
}
