<?php

namespace Tests\Feature;

use App\Http\Controllers\DinasEmployeeRequestController;
use App\Models\TrnDinasNewModel;
use App\Models\TrnDinasRescheduleRequestModel;
use App\Models\TrnDinasBookingCancellationModel;
use App\Services\DinasRefusal;
use Illuminate\Http\Request;
use RuntimeException;
use Tests\Support\DinasDatabaseTestCase;

class DinasFileAdjustmentTest extends DinasDatabaseTestCase
{
    public function test_requester_can_read_staged_offer_and_cancellation_evidence_from_own_trip(): void
    {
        [$row, , $round] = $this->bookedTransport();
        $this->table('trn_dinas_hotel', ['id_destination']);
        $request = new TrnDinasRescheduleRequestModel();
        $request->forceFill(['id_dinas' => 'TEST-TRIP', 'id_round' => $round->id, 'offer' => ['booking_file_path' => 'replacement.pdf']])->save();
        $cancellation = new TrnDinasBookingCancellationModel();
        $cancellation->forceFill(['id_round' => $round->id, 'status' => 'completed', 'cancellation_file_path' => 'cancellation.pdf'])->save();
        $controller = new DinasFileAdjustmentHarness();
        foreach (['replacement.pdf', 'cancellation.pdf'] as $file) {
            try {
                $controller->file(new Request(['id' => 'TEST-TRIP', 'file_path' => $file]));
            } catch (RuntimeException $e) {
                if ($e->getMessage() !== 'Response captured') { throw $e; }
            }
            $this->assertSame('RklMRQ==', $controller->payload['data']['file']);
        }
    }

    public function test_another_trips_file_is_not_accepted_as_requester_input(): void
    {
        $this->bookedTransport();
        $this->table('trn_dinas_hotel', ['id_destination']);
        $request = new TrnDinasRescheduleRequestModel();
        $request->forceFill(['id_dinas' => 'OTHER-TRIP', 'id_round' => 999, 'offer' => ['booking_file_path' => 'private.pdf']])->save();
        $this->expectException(DinasRefusal::class);
        (new DinasFileAdjustmentHarness())->file(new Request(['id' => 'TEST-TRIP', 'file_path' => 'private.pdf']));
    }
}

class DinasFileAdjustmentHarness extends DinasEmployeeRequestController
{
    public array $payload = [];
    public function getNik(mixed $token): string { return 'EMP'; }
    protected function employee_trip(mixed $id): ?TrnDinasNewModel { return TrnDinasNewModel::find($id); }
    public function resolve_storage_file(string $file_path): ?string { return __FILE__; }
    public function base64Image(string $path): string { return 'RklMRQ=='; }
    public function jsonTrue(mixed $param = false, mixed $code = false): never { $this->payload = $param; throw new RuntimeException('Response captured'); }
    public function jsonFalse(mixed $param = false, mixed $code = false): never { throw new DinasRefusal(is_array($param) ? $param['message'] : (string) $param); }
}
