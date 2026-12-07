<?php

namespace Tests\Feature;

use App\Http\Controllers\DinasEmployeeRequestController;
use App\Services\DinasSpecialAccessService;
use Illuminate\Http\Request;
use Mockery;
use Tests\TestCase;

class DinasEmployeeLookupTest extends TestCase
{
    public function test_hotel_lookup_rechecks_target_permissions_before_querying_hotels(): void
    {
        $policy = Mockery::mock(DinasSpecialAccessService::class);
        $policy->shouldReceive('can_request_for')->with('ACTOR', 'TARGET')->andReturn(false);
        app()->instance(DinasSpecialAccessService::class, $policy);
        $controller = new class extends DinasEmployeeRequestController {
            public function getNik(mixed $token): string { return 'ACTOR'; }
            public function jsonFalse(mixed $param = false, mixed $code = false): never { throw new \RuntimeException('Denied', (int) $code); }
        };
        $this->expectExceptionCode(403);
        $controller->hotels(new Request(['nik' => 'TARGET']));
    }
}
