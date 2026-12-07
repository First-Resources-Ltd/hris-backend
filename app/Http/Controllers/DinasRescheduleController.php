<?php

namespace App\Http\Controllers;

use App\Models\TrnDinasHotelModel;
use App\Models\TrnDinasRescheduleRequestModel;
use App\Models\TrnDinasTransportModel;
use App\Services\ApprovalEmailService;
use App\Services\DinasBookingRoundService;
use App\Services\DinasCancellationService;
use App\Services\DinasRefusal;
use App\Services\DinasRescheduleService;
use Illuminate\Http\Request;

class DinasRescheduleController extends DinasOMController
{
    public function transport(Request $request): void { $this->create($request, TrnDinasTransportModel::class); }
    public function hotel(Request $request): void { $this->create($request, TrnDinasHotelModel::class); }

    private function create(Request $request, string $class): void
    {
        $by = (string) $this->getNik($request->bearerToken());
        $result = null;
        $this->in_transaction(function () use ($request, $class, $by, &$result): void {
            [$row] = (new DinasBookingRoundService())->lock_booking($class, $request->input('id'));
            $result = (new DinasRescheduleService())->request($row, $request->all(), $by);
        }, 'Failed to request reschedule');
        if ($result->status === 'waiting_superior') {
            (new ApprovalEmailService())->send_dinas_reschedule((int) $result->id);
        }
        $this->jsonTrue(['message' => 'Reschedule requested', 'data' => $result]);
    }

    public function inbox(Request $request): void
    {
        $by = (string) $this->getNik($request->bearerToken());
        $data = TrnDinasRescheduleRequestModel::where('approver_nik', $by)->where('status', 'waiting_superior')
            ->where('created_by', '<>', $by)->orderByDesc('id')->paginate(20);
        $this->jsonTrue(['data' => $data->items(), 'current_page' => $data->currentPage(), 'total_page' => $data->lastPage()]);
    }

    public function decide(Request $request): void
    {
        $by = (string) $this->getNik($request->bearerToken());
        $result = null;
        $this->in_transaction(function () use ($request, $by, &$result): void {
            $record = $this->locked_request($request);
            $approve = $request->input('approve');
            // An empty "reason" reaches here as null (ConvertEmptyStringsToNull), so treat null like a missing key.
            /** @var mixed $reason */
            $reason = $request->input('reason') ?? '';
            if (! in_array($approve, [0, 1, '0', '1', false, true], true) || ! is_string($reason)) {
                throw DinasRefusal::key('approve_must_be_0_or_1_and_reason_must_be_text');
            }
            $result = (new DinasRescheduleService())->decide_superior($record, (bool) $approve, $reason, $by);
        }, 'Failed to decide reschedule');
        $this->jsonTrue(['message' => 'Reschedule decided', 'data' => $result]);
    }

    public function process(Request $request): void
    {
        $by = (string) $this->getNik($request->bearerToken());
        $result = null;
        $this->in_transaction(function () use ($request, $by, &$result): void {
            $record = $this->locked_request($request);
            $available = $request->input('available');
            $fee = $request->input('biaya_reschedule', 0);
            /** @var mixed $reason */
            $reason = $request->input('reason') ?? '';
            if (! in_array($available, [0, 1, '0', '1', false, true], true) || ! is_scalar($fee)
                || ! preg_match('/^\d+$/', (string) $fee) || (float) $fee > 2147483647 || ! is_string($reason)) {
                throw DinasRefusal::key('reschedule_decision_invalid');
            }
            $result = (new DinasRescheduleService())->process_available($record, (bool) $available, $reason, (int) $fee, $by);
        }, 'Failed to process reschedule');
        $this->jsonTrue(['message' => 'Reschedule processed', 'data' => $result]);
    }

    private function locked_request(Request $request): TrnDinasRescheduleRequestModel
    {
        $id = $request->input('id');
        $reference = is_scalar($id) ? TrnDinasRescheduleRequestModel::find($id) : null;
        if (! $reference) {
            throw DinasRefusal::key('reschedule_request_not_found');
        }
        $class = $reference->item_type === 'transport' ? TrnDinasTransportModel::class : TrnDinasHotelModel::class;
        [$row, $trip] = (new DinasBookingRoundService())->lock_booking($class, $reference->item_id);
        $this->refuse_if_closed($trip);
        (new DinasCancellationService())->refuse_if_cancellation_pending($trip);
        (new DinasBookingRoundService())->expected($row, $request->input('id_round'));

        return TrnDinasRescheduleRequestModel::where('id', $reference->id)->lockForUpdate()->firstOrFail();
    }
}
