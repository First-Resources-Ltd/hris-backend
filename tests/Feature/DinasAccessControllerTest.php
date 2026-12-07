<?php

namespace Tests\Feature;

use App\Http\Controllers\DinasAccessController;
use App\Services\DinasAccessPermissionService;
use App\Services\DinasSpecialAccessService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Mockery;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class DinasAccessControllerTest extends TestCase
{
    public function test_options_use_json_true_and_the_authenticated_nik(): void
    {
        $options = Mockery::mock(DinasSpecialAccessService::class);
        $options->shouldReceive('options_for')->once()->with('ACTOR', '', 1, 50)
            ->andReturn(new LengthAwarePaginator([['nik' => 'TARGET', 'nama' => 'Target', 'is_golden_ticket' => false]], 1, 50));
        app()->instance(DinasSpecialAccessService::class, $options);
        $request = new Request(['requester_nik' => 'FORGED']);
        $request->attributes->set('nik', 'ACTOR');
        $controller = new DinasAccessResponseHarness();
        $controller->employee_option($request);
        $this->assertSame('TARGET', $controller->payload['data'][0]['nik'] ?? null);
        $this->assertSame(1, $controller->payload['total'] ?? null);
        $this->assertSame(200, $controller->status);
    }

    public function test_permission_refusal_uses_json_false(): void
    {
        $permission = Mockery::mock(DinasAccessPermissionService::class);
        $permission->shouldReceive('require_key')->andThrow(new HttpException(403, 'Access denied'));
        app()->instance(DinasAccessPermissionService::class, $permission);
        $request = Request::create('/api/dinas_target_access', 'POST');
        $request->attributes->set('nik', 'ACTOR');
        $controller = new DinasAccessResponseHarness();
        $controller->special_access($request);
        $this->assertSame(403, $controller->status);
        $this->assertSame('Access denied', $controller->payload['message'] ?? null);
    }

    public function test_validation_refusal_uses_json_false(): void
    {
        $controller = new DinasAccessResponseHarness();
        $request = new Request(['page' => ['invalid']]);
        $request->attributes->set('nik', 'ACTOR');
        $controller->employee_option($request);
        $this->assertSame(422, $controller->status);
        $this->assertArrayHasKey('page', $controller->payload['errors'] ?? []);
    }
}

class DinasAccessResponseHarness extends DinasAccessController
{
    public ?array $payload = null;
    public int $status = 200;

    public function jsonTrue(mixed $param = false): void { $this->payload = $param; }

    public function jsonFalse(mixed $param = false, mixed $code = false): void
    {
        $this->payload = is_array($param) ? $param : ['message' => $param];
        $this->status = $code ?: 400;
    }
}
