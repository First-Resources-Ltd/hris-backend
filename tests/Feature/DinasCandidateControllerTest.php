<?php

namespace Tests\Feature;

use App\Http\Controllers\DinasOMCandidateController;
use App\Services\DinasRefusal;
use App\Services\DinasCandidateService;
use App\Models\TrnDinasNewModel;
use App\Models\TrnDinasPassengerModel;
use Mockery;
use Illuminate\Http\Request;
use ReflectionMethod;
use RuntimeException;
use Tests\TestCase;

class DinasCandidateControllerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'no_database', 'database.connections' => []]);
    }

    public function test_family_only_departure_uses_the_selected_familys_transport(): void
    {
        $destination = ['transports' => [
            ['departure_at' => '2026-12-03 10:00', 'passengers' => ['child']],
            ['departure_at' => '2026-12-04 10:00', 'passengers' => ['wife']],
        ]];
        $method = new ReflectionMethod(DinasOMCandidateController::class, 'candidate_departure');
        $this->assertSame('2026-12-03', $method->invoke(new DinasOMCandidateController(), $destination, false));
    }

    public function test_candidate_departure_still_comes_from_the_candidates_transport(): void
    {
        $destination = ['transports' => [
            ['departure_at' => '2026-12-01 10:00', 'passengers' => ['child']],
            ['departure_at' => '2026-12-03 10:00', 'passengers' => ['candidate']],
        ]];
        $method = new ReflectionMethod(DinasOMCandidateController::class, 'candidate_departure');
        $this->assertSame('2026-12-03', $method->invoke(new DinasOMCandidateController(), $destination, true));
    }

    public function test_family_only_departure_rejects_empty_transport_selection(): void
    {
        $this->expectException(DinasRefusal::class);
        (new ReflectionMethod(DinasOMCandidateController::class, 'candidate_departure'))->invoke(new DinasOMCandidateController(), ['transports' => []], false);
    }

    public function test_array_candidate_travels_is_refused_before_database_access(): void
    {
        $controller = new class extends DinasOMCandidateController {
            public function getNik(mixed $token): string { return 'OM001'; }
            public function jsonFalse(mixed $param = false, mixed $code = false): never
            {
                throw new RuntimeException($param['message']);
            }
        };
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Candidate travels must be 0 or 1');
        $controller->create_dinas_candidate(new Request(['kode_candidate' => 'CAND001', 'candidate_travels' => [], 'destination' => []]));
    }

    public function test_family_only_creation_saves_selected_family_without_adding_candidate(): void
    {
        $controller = new class extends DinasOMCandidateController {
            public array $saved = [];
            protected function save_new(mixed $model, string $user): void
            {
                $model->id = count($this->saved) + 1;
                $this->saved[] = $model;
            }
        };
        $trip = new TrnDinasNewModel();
        $trip->forceFill(['id' => 'DNS001', 'kode_candidate' => 'CAND001', 'candidate_travels' => 0]);
        $service = Mockery::mock(DinasCandidateService::class)->makePartial();
        $service->shouldReceive('fill_relative')->withArgs(function (TrnDinasPassengerModel $passenger, TrnDinasNewModel $selected_trip, mixed $id) use ($trip): bool {
            $passenger->id_candidate_family = $id;
            return $selected_trip === $trip && $id === 31;
        })->once();
        $method = new ReflectionMethod(DinasOMCandidateController::class, 'create_candidate_passengers');
        $refs = $method->invoke($controller, $trip, ['family' => [['id_candidate_family' => 31, 'ref' => 'child']]], 'OM001', $service);

        $this->assertSame(['child' => 1], $refs);
        $this->assertCount(1, $controller->saved);
        $this->assertSame(31, $controller->saved[0]->id_candidate_family);
        $this->assertFalse((bool) $controller->saved[0]->is_candidate);
    }
}
