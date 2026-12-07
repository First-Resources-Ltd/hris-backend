<?php

namespace Tests\Feature;

use App\Services\DinasSpecialAccessService;
use Mockery;
use Tests\TestCase;

class DinasEmployeeOptionTest extends TestCase
{
    public function test_explicit_access_is_directional_and_deduplicated(): void
    {
        $this->assertTrue(class_exists(DinasSpecialAccessService::class));
        $policy = Mockery::mock(DinasSpecialAccessService::class)->makePartial()->shouldAllowMockingProtectedMethods();
        $policy->shouldReceive('explicit_niks')->with('A')->andReturn(['B', 'B', 'INACTIVE']);
        $policy->shouldReceive('explicit_niks')->with('B')->andReturn([]);
        $policy->shouldReceive('superior_niks')->andReturn([]);
        $policy->shouldReceive('active_niks')->andReturnUsing(static fn (array $niks): array => array_values(array_intersect($niks, ['A', 'B'])));
        $this->assertSame(['A', 'B'], $policy->allowed_niks('A'));
        $this->assertTrue($policy->can_request_for('A', 'B'));
        $this->assertFalse($policy->can_request_for('B', 'A'));
        $this->assertFalse($policy->can_request_for('', 'A'));
    }

    public function test_explicit_access_does_not_apply_job_level_restrictions(): void
    {
        $this->assertTrue(class_exists(DinasSpecialAccessService::class));
        $policy = Mockery::mock(DinasSpecialAccessService::class)->makePartial()->shouldAllowMockingProtectedMethods();
        $policy->shouldReceive('explicit_niks')->andReturn(['SAME', 'LOWER', 'ABOVE_H']);
        $policy->shouldReceive('superior_niks')->andReturn(['HIGHER']);
        $policy->shouldReceive('active_niks')->andReturnUsing(static fn (array $niks): array => $niks);
        $this->assertSame(['A', 'SAME', 'LOWER', 'ABOVE_H', 'HIGHER'], $policy->allowed_niks('A'));
    }
}
