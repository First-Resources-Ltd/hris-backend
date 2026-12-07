<?php

namespace Tests\Unit;

use App\Services\DinasHierarchyService;
use PHPUnit\Framework\TestCase;

class DinasHierarchyTest extends TestCase
{
    public function test_walk_skips_vacancy_and_same_level_and_stops_cycles(): void
    {
        $this->assertTrue(class_exists(DinasHierarchyService::class));
        $nodes = [1 => 2, 2 => 3, 3 => 4, 4 => 5, 5 => 2];
        $holders = [2 => [['nik' => 'C5', 'group' => 'C']], 4 => [['nik' => 'D', 'group' => 'D']], 5 => [['nik' => 'I', 'group' => 'I']]];
        $this->assertSame(['D'], (new DinasHierarchyService())->select_superiors('C', [1], $nodes, $holders));
    }

    public function test_below_c_and_unknown_requesters_get_no_automatic_access(): void
    {
        $this->assertTrue(class_exists(DinasHierarchyService::class));
        $service = new DinasHierarchyService();
        $this->assertSame([], $service->select_superiors('B', [1], [1 => 2], [2 => [['nik' => 'D', 'group' => 'D']]]));
        $this->assertSame([], $service->select_superiors('', [1], [1 => 2], [2 => [['nik' => 'D', 'group' => 'D']]]));
        $this->assertSame([], $service->select_superiors('H', [1], [1 => 2], [2 => [['nik' => 'H2', 'group' => 'H']]]));
    }

    public function test_multiple_branches_union_holders_without_including_own_seat(): void
    {
        $this->assertTrue(class_exists(DinasHierarchyService::class));
        $holders = [1 => [['nik' => 'OWN_SEAT', 'group' => 'H']], 3 => [['nik' => 'E', 'group' => 'E']], 4 => [['nik' => 'E', 'group' => 'E'], ['nik' => 'H', 'group' => 'H']]];
        $this->assertSame(['E', 'H'], (new DinasHierarchyService())->select_superiors('C', [1, 2], [1 => 3, 2 => 4, 3 => null, 4 => null], $holders));
    }
}
