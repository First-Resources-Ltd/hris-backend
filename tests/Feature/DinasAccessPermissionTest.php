<?php

namespace Tests\Feature;

use App\Services\DinasAccessPermissionService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class DinasAccessPermissionTest extends TestCase
{
    public function test_missing_key_is_denied_even_with_access_check_off(): void
    {
        $this->assertTrue(class_exists(DinasAccessPermissionService::class));
        config(['access.mode' => 'off', 'services.users_api.url' => 'http://users.test']);
        Cache::flush();
        Http::fake(['*' => Http::response(['data' => ['keys' => []]])]);
        try {
            (new DinasAccessPermissionService())->require_key('A', 'token-a', 'app.dinas.target.create');
            $this->fail('Missing permission was accepted');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_permissions_are_scoped_to_the_callers_token(): void
    {
        $this->assertTrue(class_exists(DinasAccessPermissionService::class));
        config(['services.users_api.url' => 'http://users.test']);
        Cache::flush();
        Http::fake(fn ($request) => Http::response(['data' => ['keys' => $request->hasHeader('Authorization', 'Bearer token-a') ? ['app.dinas.target.create'] : []]]));
        $service = new DinasAccessPermissionService();
        $service->require_key('A', 'token-a', 'app.dinas.target.create');
        try {
            $service->require_key('A', 'token-b', 'app.dinas.target.create');
            $this->fail('Another token inherited cached authority');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        Http::assertSentCount(2);
    }

    public function test_upstream_failure_is_not_treated_as_permission(): void
    {
        $this->assertTrue(class_exists(DinasAccessPermissionService::class));
        config(['services.users_api.url' => 'http://users.test']);
        Cache::flush();
        Http::fake(['*' => Http::response([], 500)]);
        try {
            (new DinasAccessPermissionService())->require_key('A', 'token', 'key');
            $this->fail('Unavailable authority was accepted');
        } catch (HttpException $e) {
            $this->assertSame(503, $e->getStatusCode());
        }
    }
}
