<?php

namespace App\Http\Controllers;

use App\Models\TrnDinasHotelModel;
use App\Models\TrnDinasTransportModel;
use App\Services\DinasBookingRoundService;
use App\Services\DinasCancellationService;
use App\Services\DinasRefusal;
use Illuminate\Http\Request;

class DinasEmployeeBookingController extends DinasOMController
{
    public function confirm_transport(Request $request): void { $this->confirm($request, TrnDinasTransportModel::class); }
    public function confirm_hotel(Request $request): void { $this->confirm($request, TrnDinasHotelModel::class); }

    // POST dinas_request/transport|hotel/cancellation: the requester asks the supplier to cancel a booked row (refund). O.M answers.
    public function request_transport_cancellation(Request $request): void { $this->request_cancellation($request, TrnDinasTransportModel::class); }
    public function request_hotel_cancellation(Request $request): void { $this->request_cancellation($request, TrnDinasHotelModel::class); }

    private function request_cancellation(Request $request, string $class): void
    {
        $by = (string) $this->getNik($request->bearerToken());
        $result = null;
        $this->in_transaction(function () use ($request, $class, $by, &$result): void {
            $rounds = new DinasBookingRoundService();
            [$row, $trip] = $rounds->lock_booking($class, $request->input('id', ''));
            if ($trip->kode_candidate !== null || $trip->created_by !== $by) {
                throw DinasRefusal::key('only_requester_can_cancel');
            }
            (new DinasCancellationService())->refuse_if_cancellation_pending($trip);
            $reason = $request->input('reason');
            if (! is_string($reason) || trim($reason) === '') {
                throw DinasRefusal::key('reason_is_required_2');
            }
            $round = $rounds->expected($row, $request->input('id_round', ''));
            $result = (new DinasCancellationService())->request_booking_cancellation($round, trim($reason), $by);
        }, 'Failed to request supplier cancellation');
        $this->jsonTrue(['message' => 'Supplier cancellation requested', 'data' => $result]);
    }

    private function confirm(Request $request, string $class): void
    {
        $by = (string) $this->getNik($request->bearerToken());
        $result = null;
        $this->in_transaction(function () use ($request, $class, $by, &$result): void {
            if (! in_array($request->input('decision'), ['accept', 'reject'], true) || ! is_string($request->input('reason') ?? '')) {
                throw DinasRefusal::key('offer_decision_or_reason_invalid');
            }
            [$row] = (new DinasBookingRoundService())->lock_booking($class, $request->input('id'));
            $result = (new DinasBookingRoundService())->confirm($row, $request->input('id_round'), $request->input('offer_version'),
                $request->input('decision') === 'accept', $request->input('reason'), $by);
        }, 'Failed to confirm booking');
        $this->jsonTrue(['message' => 'Booking offer decided', 'data' => $result]);
    }
}
