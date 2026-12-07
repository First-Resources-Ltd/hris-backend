<?php

namespace Tests\Feature;

use App\Models\TrnDinasNewModel;
use App\Services\DinasApprovalService;
use App\Services\GoldenTicketService;
use Mockery;
use Illuminate\Database\Eloquent\Builder;
use Tests\TestCase;

class GoldenTicketTest extends TestCase
{
    public function test_historical_final_scope_accepts_superior_approval_history(): void
    {
        $inner = Mockery::mock(Builder::class);
        $inner->shouldReceive('whereIn')->once()->with('step', ['superior', 'om'])->andReturnSelf();
        $inner->shouldReceive('where')->once()->with('action', 'approved')->andReturnSelf();
        $outer = Mockery::mock(Builder::class);
        $outer->shouldReceive('whereHas')->with('approvals', Mockery::on(static function (callable $constraint) use ($inner): bool {
            $constraint($inner);

            return true;
        }))->andReturnSelf();
        $this->assertSame($outer, (new TrnDinasNewModel())->scopeEverApprovedFinal($outer));
    }

    public function test_target_ticket_completes_both_approval_fields_without_a_superior(): void
    {
        $this->assertTrue(class_exists(GoldenTicketService::class));
        $trip = $this->trip();
        $service = Mockery::mock(GoldenTicketService::class)->makePartial();
        $service->shouldReceive('has_ticket')->with('TARGET', 'dinas')->andReturn(true);
        $log = Mockery::mock(DinasApprovalService::class);
        $log->shouldReceive('log')->once()->with($trip, 'superior', 'approved', 'ACTOR', 'Golden ticket exemption', true);
        app()->instance(DinasApprovalService::class, $log);
        $this->assertTrue($service->auto_approve($trip, 'ACTOR'));
        $this->assertNotNull($trip->approved_at);
        $this->assertSame($trip->approved_at, $trip->approved_final_at);
        $this->assertSame('ACTOR', $trip->approved_by);
        $this->assertSame('ACTOR', $trip->approved_final_by);
        $this->assertNull($trip->approver_nik);
        $this->assertTrue($service->auto_approve($trip, 'ACTOR'));
    }

    public function test_requesters_ticket_does_not_exempt_the_target(): void
    {
        $this->assertTrue(class_exists(GoldenTicketService::class));
        $trip = $this->trip();
        $service = Mockery::mock(GoldenTicketService::class)->makePartial();
        $service->shouldReceive('has_ticket')->with('TARGET', 'dinas')->andReturn(false);
        $this->assertFalse($service->auto_approve($trip, 'ACTOR'));
        $this->assertNull($trip->approved_at);
        $this->assertNull($trip->approved_final_at);
    }

    public function test_candidate_with_no_employee_is_not_a_golden_ticket_trip(): void
    {
        $this->assertTrue(class_exists(GoldenTicketService::class));
        $trip = $this->trip();
        $trip->nik = null;
        $trip->kode_candidate = 'CANDIDATE';
        $service = Mockery::mock(GoldenTicketService::class)->makePartial();
        $service->shouldNotReceive('has_ticket');
        $this->assertFalse($service->auto_approve($trip, 'ACTOR'));
    }

    public function test_superior_history_counts_as_final_in_both_repositories(): void
    {
        $trip = $this->trip();
        $trip->setRelation('approvals', collect([(object) ['step' => 'superior', 'action' => 'approved']]));
        $this->assertTrue($trip->ever_approved_final);
    }

    private function trip(): TrnDinasNewModel
    {
        $trip = Mockery::mock(TrnDinasNewModel::class)->makePartial();
        $trip->shouldReceive('save')->andReturn(true);
        $trip->nik = 'TARGET';
        $trip->created_by = 'ACTOR';
        $trip->revision = 1;
        $trip->employee_travels = 1;
        $trip->approver_nik = null;

        return $trip;
    }
}
