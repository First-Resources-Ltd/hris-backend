<?php

namespace App\Http\Controllers;

use App\Models\TrnDinasHotelModel;
use App\Models\TrnDinasTransportModel;
use App\Services\DinasBookingRoundService;
use App\Services\DinasBookingService;
use App\Services\DinasCancellationService;
use App\Services\DinasNotificationService;
use App\Services\DinasRefusal;
use App\Services\DinasRowChangeRequestService;
use Illuminate\Http\Request;

class DinasRowChangeController extends DinasOMController
{
    public function withdraw_transport(Request $request): void { $this->close($request, TrnDinasTransportModel::class, false); }
    public function withdraw_hotel(Request $request): void { $this->close($request, TrnDinasHotelModel::class, false); }
    public function decline_transport(Request $request): void { $this->close($request, TrnDinasTransportModel::class, true); }
    public function decline_hotel(Request $request): void { $this->close($request, TrnDinasHotelModel::class, true); }

    private function close(Request $request, string $class, bool $om): void
    {
        $by = (string) $this->getNik($request->bearerToken());
        $this->in_transaction(function () use ($request, $class, $om, $by): void {
            [$row, $trip] = (new DinasBookingRoundService())->lock_booking($class, $request->input('id'));
            (new DinasCancellationService())->refuse_if_cancellation_pending($trip);
            if (! is_scalar($request->input('offer_version')) || ! preg_match('/^[1-9]\d*$/', (string) $request->input('offer_version'))) {
                throw DinasRefusal::key('offer_version_is_required');
            }
            (new DinasBookingRoundService())->expected($row, $request->input('id_round'), $request->input('offer_version'));
            if ($om) {
                (new DinasBookingService())->refuse_unless_om($by);
            } elseif ($trip->created_by !== $by) {
                throw DinasRefusal::key('only_the_requester_can_withdraw_a_booking_change');
            }
            $reason = $request->input('reason');
            if (! is_string($reason) || trim($reason) === '') {
                throw DinasRefusal::key('reason_is_required_2');
            }
            (new DinasRowChangeRequestService())->close($row, $by, $reason);
            app(DinasNotificationService::class)->booked($trip->id);
        }, 'Failed to close booking change');
        $this->jsonTrue(['message' => 'Booking change closed; confirm the original offer again']);
    }
}
