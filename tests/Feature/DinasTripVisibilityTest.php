<?php

namespace Tests\Feature;

use App\Http\Controllers\DinasEmployeeRequestController;
use App\Models\TrnDinasNewModel;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Support\DinasDatabaseTestCase;

// In-memory: on an Employee trip the cancellation and reschedule superior is not the trip's approver_nik.
class DinasTripVisibilityTest extends DinasDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('en');
        $this->table('trn_dinas_cancellation', ['id_dinas', 'pending_id_dinas', 'status', 'decided_reason', 'approver_nik']);
        (new TrnDinasNewModel())->forceFill(['id' => 'TRIP-1', 'nik' => 'TRAVELLER', 'created_by' => 'EMP', 'approver_nik' => 'B_SUP', 'revision' => 1])->save();
    }

    public function test_trip_owners_and_the_first_approver_can_open_it(): void
    {
        foreach (['TRAVELLER', 'EMP', 'B_SUP'] as $user) {
            $this->assertSame('TRIP-1', (new DinasEmployeeVisibilityHarness())->open('TRIP-1', $user)->id);
        }
    }

    public function test_a_stranger_cannot_open_the_trip(): void
    {
        $this->expectExceptionMessage('not found');
        (new DinasEmployeeVisibilityHarness())->open('TRIP-1', 'STRANGER');
    }

    public function test_the_cancellation_superior_can_open_the_trip(): void
    {
        DB::table('trn_dinas_cancellation')->insert(['id_dinas' => 'TRIP-1', 'status' => 'pending', 'approver_nik' => 'A_SUP']);

        $this->assertSame('TRIP-1', (new DinasEmployeeVisibilityHarness())->open('TRIP-1', 'A_SUP')->id);
    }

    public function test_the_reschedule_superior_can_open_the_trip(): void
    {
        DB::table('trn_dinas_reschedule_request')->insert(['id_dinas' => 'TRIP-1', 'status' => 'waiting_superior', 'approver_nik' => 'A_SUP']);

        $this->assertSame('TRIP-1', (new DinasEmployeeVisibilityHarness())->open('TRIP-1', 'A_SUP')->id);
    }

    public function test_someone_in_the_approval_log_can_open_the_trip(): void
    {
        DB::table('trn_dinas_new_approval')->insert(['id_dinas' => 'TRIP-1', 'revision' => 1, 'step' => 'superior', 'action' => 'approved', 'created_by' => 'B_SUP_OLD']);

        $this->assertSame('TRIP-1', (new DinasEmployeeVisibilityHarness())->open('TRIP-1', 'B_SUP_OLD')->id);
    }

    public function test_a_request_on_another_trip_does_not_open_this_one(): void
    {
        DB::table('trn_dinas_cancellation')->insert(['id_dinas' => 'TRIP-2', 'status' => 'pending', 'approver_nik' => 'A_SUP']);

        $this->expectExceptionMessage('not found');
        (new DinasEmployeeVisibilityHarness())->open('TRIP-1', 'A_SUP');
    }
}

class DinasEmployeeVisibilityHarness extends DinasEmployeeRequestController
{
    public function open(string $id, string $user): TrnDinasNewModel
    {
        return $this->visible_trip($id, $user);
    }

    public function jsonFalse(mixed $param = false, mixed $code = false): never
    {
        throw new RuntimeException(is_string($param) ? $param : (string) ($param['message'] ?? 'Denied'));
    }
}
