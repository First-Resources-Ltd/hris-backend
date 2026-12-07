<?php

namespace Tests\Feature;

use App\Http\Controllers\DinasOMCreateController;
use App\Models\BiodataModel;
use App\Services\GoldenTicketService;
use Illuminate\Http\Request;
use Mockery;
use Tests\TestCase;

class DinasOmGoldenTicketTest extends TestCase
{
    public function test_om_can_submit_for_superiorless_golden_target_without_explicit_permission(): void
    {
        $this->assertTrue(method_exists(DinasOMCreateController::class, 'request_employee'));
        $golden = Mockery::mock(GoldenTicketService::class);
        $golden->shouldReceive('has_ticket')->with('TARGET', 'dinas')->andReturn(true);
        app()->instance(GoldenTicketService::class, $golden);
        $controller = new class extends DinasOMCreateController {
            public function getNik(mixed $token): string { return 'OM'; }
            protected function request_employee(string $nik): ?BiodataModel
            {
                $employee = new BiodataModel();
                $employee->nik = $nik;

                return $employee;
            }
            protected function request_activity(): ?string { return 'DINAS'; }
            protected function in_transaction(callable $work, string $failure): void { throw new \RuntimeException('Reached OM transaction'); }
            public function jsonFalse(mixed $param = false, mixed $code = false): never { throw new \RuntimeException('Refused'); }
        };
        $this->expectExceptionMessage('Reached OM transaction');
        $controller->create_dinas(new Request(['nik' => 'TARGET']));
    }
}
