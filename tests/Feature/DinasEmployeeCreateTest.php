<?php

namespace Tests\Feature;

use App\Http\Controllers\DinasEmployeeRequestController;
use App\Services\DinasSpecialAccessService;
use Illuminate\Http\Request;
use Mockery;
use Tests\TestCase;
use Illuminate\Support\Facades\DB;
use ReflectionMethod;

class DinasEmployeeCreateTest extends TestCase
{
    public function test_id_generation_uses_the_hris_transaction_schema_binding(): void
    {
        DB::shouldReceive('selectOne')->once()->with(Mockery::on(static fn (string $sql): bool => str_contains($sql, resolve('db_ess_transaction').'generate_id_dinas_new()')))
            ->andReturn((object) ['id' => 'DNS/2026/11/00001']);
        $method = new ReflectionMethod(DinasEmployeeRequestController::class, 'new_trip_id');
        $this->assertSame('DNS/2026/11/00001', $method->invoke(new DinasEmployeeRequestController()));
    }

    public function test_employee_creation_denies_an_ungranted_same_level_target(): void
    {
        $this->assertTrue(class_exists(DinasEmployeeRequestController::class));
        $policy = Mockery::mock(DinasSpecialAccessService::class);
        $policy->shouldReceive('can_request_for')->with('C1', 'C5')->andReturn(false);
        app()->instance(DinasSpecialAccessService::class, $policy);
        $controller = new class extends DinasEmployeeRequestController {
            public function getNik(mixed $token): string { return 'C1'; }
            public function jsonFalse(mixed $param = false, mixed $code = false): never
            {
                throw new \RuntimeException(is_array($param) ? $param['message'] : (string) $param, (int) $code);
            }
        };
        try {
            $controller->create(new Request(['nik' => 'C5']));
            $this->fail('Target was accepted');
        } catch (\RuntimeException $e) {
            $this->assertSame(403, $e->getCode());
        }
    }
}
