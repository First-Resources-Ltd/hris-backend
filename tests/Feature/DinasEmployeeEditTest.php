<?php

namespace Tests\Feature;

use App\Http\Controllers\DinasEmployeeRequestEditController;
use App\Models\TrnDinasNewModel;
use App\Services\DinasApprovalService;
use App\Services\GoldenTicketService;
use App\Services\DinasApproverService;
use App\Services\DinasRefusal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class DinasEmployeeEditTest extends TestCase
{
    public function test_ticket_revoked_during_an_edit_cannot_leave_it_pending_without_a_superior(): void
    {
        $trip = $this->trip(true);
        $trip->approver_nik = null;
        $controller = $this->controller($trip, false);
        $golden = Mockery::mock(GoldenTicketService::class);
        $golden->shouldReceive('has_ticket')->andReturn(true);
        $golden->shouldReceive('auto_approve')->andReturn(false);
        app()->instance(GoldenTicketService::class, $golden);
        $approver = Mockery::mock(DinasApproverService::class);
        $approver->shouldReceive('resolve_for_trip')->andThrow(new DinasRefusal('Superior missing after ticket revocation'));
        app()->instance(DinasApproverService::class, $approver);
        $this->expectExceptionMessage('Superior missing after ticket revocation');

        $controller->update_header(new Request(['id' => 'TRIP']));
    }

    public function test_golden_header_edit_stays_approved_without_an_email(): void
    {
        $trip = $this->trip(true);
        $controller = $this->controller($trip, false);
        $golden = Mockery::mock(GoldenTicketService::class)->makePartial();
        $golden->shouldReceive('has_ticket')->with('TARGET', 'dinas')->andReturn(true);
        app()->instance(GoldenTicketService::class, $golden);
        $logs = Mockery::mock(DinasApprovalService::class);
        $logs->shouldReceive('log')->once();
        app()->instance(DinasApprovalService::class, $logs);

        $controller->update_header(new Request(['id' => 'TRIP']));

        $this->assertSame(2, $trip->revision);
        $this->assertNotNull($trip->approved_at);
        $this->assertSame($trip->approved_at, $trip->approved_final_at);
        $this->assertSame('Approved', $trip->status);
    }

    /** @return array<string, array{string, bool}> */
    public static function bookingEdits(): array
    {
        $cases = [];
        foreach (['insert_transport', 'update_transport', 'insert_hotel', 'update_hotel'] as $method) {
            foreach ([false, true] as $approved) {
                $cases[$method.($approved ? '_approved' : '_pending')] = [$method, $approved];
            }
        }

        return $cases;
    }

    #[DataProvider('bookingEdits')]
    public function test_booking_additions_and_edits_preserve_superior_approval(string $method, bool $approved): void
    {
        $trip = $this->trip($approved);
        $before = $trip->only(['approved_at', 'approved_by', 'approved_final_at', 'approved_final_by', 'revision']);
        $controller = $this->controller($trip, false);

        $controller->$method(new Request(['id' => 'ROW', 'id_destination' => 'LEG']));

        $this->assertSame($before, $trip->only(array_keys($before)));
        $this->assertSame($approved ? 'Approved' : 'Pending Superior', $trip->status);
        $this->assertTrue($controller->answered);
    }

    public function test_dinas_edit_resets_approval_and_requests_superior_approval(): void
    {
        $trip = $this->trip(true);
        $controller = $this->controller($trip, true);
        // Re-approval goes to the requester's superior; the test has no biodata, so give the lookup an answer.
        $approver = Mockery::mock(DinasApproverService::class);
        $approver->shouldReceive('requester_superior')->andReturn('SUPERIOR');
        app()->instance(DinasApproverService::class, $approver);

        $controller->update_header(new Request(['id' => 'TRIP', 'purpose' => 'Revised purpose']));

        $this->assertNull($trip->approved_at);
        $this->assertNull($trip->approved_by);
        $this->assertNull($trip->approved_final_at);
        $this->assertNull($trip->approved_final_by);
        $this->assertSame(2, $trip->revision);
        $this->assertSame('Pending Superior', $trip->status);
        $this->assertTrue($controller->answered);
    }

    public function test_dinas_edit_while_pending_stays_pending(): void
    {
        $trip = $this->trip(false);
        $controller = $this->controller($trip, false);

        $controller->update_header(new Request(['id' => 'TRIP']));

        $this->assertSame('Pending Superior', $trip->status);
        $this->assertSame(1, $trip->revision);
        $this->assertTrue($controller->answered);
    }

    private function trip(bool $approved): TrnDinasNewModel
    {
        /** @var TrnDinasNewModel $trip */
        $trip = Mockery::mock(TrnDinasNewModel::class)->makePartial();
        $trip->shouldReceive('save')->andReturn(true);
        $trip->id = 'TRIP';
        $trip->created_by = 'REQUESTER';
        $trip->nik = 'TARGET';
        $trip->approver_nik = 'SUPERIOR';
        $trip->revision = 1;
        $trip->employee_travels = 0;
        $trip->approved_at = $approved ? '2026-11-01 10:00:00' : null;
        $trip->approved_by = $approved ? 'SUPERIOR' : null;
        $trip->approved_final_at = $trip->approved_at;
        $trip->approved_final_by = $trip->approved_by;
        $trip->setRelation('approvals', collect());
        $trip->setRelation('destinations', collect());

        return $trip;
    }

    private function controller(TrnDinasNewModel $trip, bool $expectEmail): DinasEmployeeEditHarness
    {
        $golden = Mockery::mock(GoldenTicketService::class);
        $golden->shouldReceive('has_ticket')->andReturn(false);
        $golden->shouldReceive('auto_approve')->andReturn(false);
        app()->instance(GoldenTicketService::class, $golden);
        // Isolate database-backed booking/cancellation checks and email delivery.
        // The endpoint's reapproval decision and the actual approval reset remain real.
        Mockery::mock('overload:App\Services\DinasCancellationService')
            ->shouldReceive('refuse_if_cancellation_pending')->andReturnNull();
        $rounds = Mockery::mock('overload:App\Services\DinasBookingRoundService');
        $rounds->shouldReceive('offer_inventory')->andReturn([]);
        $rounds->shouldReceive('reconcile_offers')->andReturnNull();
        Mockery::mock('overload:App\Services\ApprovalEmailService')
            ->shouldReceive('send_dinas_superior')->with('TRIP')->times($expectEmail ? 1 : 0);

        return new DinasEmployeeEditHarness($trip);
    }
}

class DinasEmployeeEditHarness extends DinasEmployeeRequestEditController
{
    public bool $answered = false;

    public function __construct(private TrnDinasNewModel $trip) {}

    public function getNik(mixed $token): string { return 'REQUESTER'; }

    protected function lock_trip(mixed $id): TrnDinasNewModel { return $this->trip; }

    protected function checked_graph(string $id, bool $is_create = false): TrnDinasNewModel { return $this->trip; }

    protected function in_transaction(callable $work, string $failure): void { $work(); }

    protected function answer(string $id, string $user, string $message): void { $this->answered = true; }

    protected function child(string $class, mixed $id, string $label, ?string $with = null): Model
    {
        $leg = new class extends Model {};
        $leg->id_dinas = 'TRIP';
        $row = new class extends Model {};
        $row->id_dinas = 'TRIP';
        $row->setRelation('leg', $leg);

        return $row;
    }

    protected function edit_trip(mixed $id, callable $change, string $message, bool $requires_reapproval = true): void
    {
        // Row persistence and graph validation are outside this test's approval scope.
        parent::edit_trip($id, static function (TrnDinasNewModel $trip, string $user): void {}, $message, $requires_reapproval);
    }
}
