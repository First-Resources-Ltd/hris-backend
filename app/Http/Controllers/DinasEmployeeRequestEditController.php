<?php

namespace App\Http\Controllers;

use App\Services\ApprovalEmailService;
use Illuminate\Support\Collection;

use DateTime;
use App\Models\TrnDinasCancellationModel;
use App\Models\TrnDinasDestinationModel;
use App\Models\TrnDinasHotelModel;
use App\Models\TrnDinasHotelPassengerModel;
use App\Models\TrnDinasNewModel;
use App\Models\TrnDinasPassengerModel;
use App\Models\TrnDinasTransportModel;
use App\Models\TrnDinasTransportPassengerModel;
use App\Services\DinasActivitySync;
use App\Services\DinasApprovalService;
use App\Services\DinasBlockService;
use App\Services\DinasBookingRoundService;
use App\Services\DinasCancellationService;
use App\Services\DinasRefusal;
use App\Services\DinasChangeLogService;
use App\Services\DinasNotificationService;
use App\Services\DinasRowChangeRequestService;
use App\Services\DinasRuleService;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Requester edits of a new dinas trip (rule G1-G4): header, guests, add / cancel leg, add / edit / cancel transport and hotel rows
 * that are not booked. Every write re-checks rules B-E on the saved graph (a failure rolls it back), F1 when the dates change, and
 * dinas edits after approval require superior reapproval (A5). Transport/hotel additions and updates preserve approval.
 * Row passengers are trip passenger ids (or "employee").
 */
class DinasEmployeeRequestEditController extends DinasEmployeeRequestController
{
    //### HEADER ####
    // PUT dinas_request/header: header columns; the employee and the activity never change.
    public function update_header(Request $request): void
    {
        $this->edit_trip($request->input('id', ''), function (TrnDinasNewModel $trip) use ($request): void {
            $this->set_fields($trip, $request->all(), self::HEADER);
            $this->check_header($trip);
            $trip->save();
            if ($request->has('destinations')) {
                $updates = $request->input('destinations');
                if (! is_array($updates)) {
                    throw DinasRefusal::key('destination_updates_must_be_a_list');
                }
                foreach ($updates as $update) {
                    if (! is_array($update)) {
                        throw DinasRefusal::key('each_destination_update_must_be_an_object');
                    }
                    $this->change_destination($trip, $update);
                }
                $this->sync_route($trip);
            }
        }, __('domain.business_trip_updated_3a0d9b'));
    }

    //### PASSENGERS ####
    // POST dinas_request/guest
    public function insert_guest(Request $request): void
    {
        $this->edit_trip($request->input('id_dinas', ''), function (TrnDinasNewModel $trip, string $user) use ($request): void {
            $guest = new TrnDinasPassengerModel();
            $guest->id_dinas = $trip->id;
            $guest->passenger_type = 'guest';
            $this->set_guest($guest, $request->all());
            $this->save_new($guest, $user);
        }, __('domain.guest_added_55ddf2'));
    }

    // PUT dinas_request/passenger: guests every guest column, the employee row the passport only.
    public function update_passenger(Request $request): void
    {
        $passenger = $this->child(TrnDinasPassengerModel::class, $request->input('id', ''), __('domain.passenger_e16c20'));

        $this->edit_trip($passenger->id_dinas, function (TrnDinasNewModel $trip, string $user) use ($request, $passenger): void {
            $passenger = TrnDinasPassengerModel::find($passenger->id);
            if ($passenger->canceled_at) {
                throw DinasRefusal::key('this_guest_has_been_removed_from_the_business_trip');
            }
            $passenger->passenger_type === 'employee'
                ? $this->set_fields($passenger, $request->all(), self::PASSPORT)
                : $this->set_guest($passenger, $request->all());
            $passenger->updated_by = $user;
            $passenger->save();
        }, __('domain.passenger_updated_26c5ff'));
    }

    // DELETE dinas_request/guest: G4, refused while the guest is on a booked row; drops the guest from the other rows.
    public function delete_guest(Request $request): void
    {
        $passenger = $this->child(TrnDinasPassengerModel::class, $request->input('id', ''), __('domain.passenger_e16c20'));

        $this->edit_trip($passenger->id_dinas, function (TrnDinasNewModel $trip, string $user) use ($passenger): void {
            $passenger = TrnDinasPassengerModel::find($passenger->id);
            if ($passenger->passenger_type === 'employee') {
                throw DinasRefusal::key('the_employee_cannot_be_removed_from_the_business_trip');
            }
            if ($passenger->canceled_at) {
                throw DinasRefusal::key('this_guest_has_already_been_removed');
            }
            $on_booked = $this->live_rows($trip)->contains(fn (mixed $row): mixed => $row->booking_at
                && $row->passengers->contains('id_passenger', $passenger->id));
            if ($on_booked) {
                throw DinasRefusal::key('cancel_booking_before_removal', [], data: ['blockers' => (new DinasCancellationService())->blockers($trip)]);
            }
            $passenger->canceled_at = Carbon::now();
            $passenger->canceled_by = $user;
            $passenger->updated_by = $user;
            $passenger->save();

            TrnDinasTransportPassengerModel::where('id_passenger', $passenger->id)->whereNull('issued_at')->delete();
            TrnDinasHotelPassengerModel::where('id_passenger', $passenger->id)->whereNull('issued_at')->delete();
        }, __('domain.guest_removed_4a8f61'));
    }

    //### DESTINATIONS ####
    // Insert before before_id, defaulting to before the return leg for routes that return to origin.
    public function insert_destination(Request $request): void
    {
        $this->edit_trip($request->input('id_dinas', ''), function (TrnDinasNewModel $trip, string $user) use ($request): void {
            $legs = TrnDinasDestinationModel::where('id_dinas', $trip->id)->whereNull('canceled_at')->orderBy('seq')->get();
            $beforeId = $request->input('before_id');
            $before = $beforeId === null ? ($trip->route_type->must_return_to_origin ? $legs->last() : null) : $legs->firstWhere('id', $beforeId);
            if ($beforeId !== null && (! is_scalar($beforeId) || ! $before)) {
                throw DinasRefusal::key('insertion_destination_does_not_belong_to_this_trip');
            }
            $this->refuse_booked_destination($trip, $before?->id, false);
            $seq = $before ? (int) $before->seq : (int) $legs->max('seq') + 1;
            TrnDinasDestinationModel::where('id_dinas', $trip->id)->whereNull('canceled_at')->where('seq', '>=', $seq)->increment('seq');
            $origin = $legs->where('seq', '<', $seq)->last()?->destination_city ?? $trip->origin_city;
            $this->create_leg($trip, $seq, array_replace($request->all(), ['origin_city' => $origin]), $this->passenger_refs($trip), $user);
            $this->sync_route($trip);
        }, __('domain.destination_added_db03fd'));
    }

    public function update_destination(Request $request): void
    {
        $leg = $this->child(TrnDinasDestinationModel::class, $request->input('id', ''), 'Destination');
        $this->edit_trip($leg->id_dinas, function (TrnDinasNewModel $trip) use ($request): void {
            $this->refuse_booked_destination($trip, $request->input('id'), true);
            $this->change_destination($trip, $request->all());
            $this->sync_route($trip);
        }, 'Destination updated');
    }

    // A booked destination changes through Reschedule, not by editing it. Refuses once the trip has started, or while a live
    // transport or hotel row on the leg $leg_id (and on the next live leg when $include_next, whose origin city changes with it)
    // is no longer Pending: booked, issued or in a reschedule. An unknown $leg_id is left to the caller's own check.
    private function refuse_booked_destination(TrnDinasNewModel $trip, mixed $leg_id, bool $include_next): void
    {
        if ($trip->start_date <= Carbon::today()->format('Y-m-d')) {
            throw DinasRefusal::key('destination_locked_trip_started');
        }
        $legs = $trip->destinations->whereNull('canceled_at')->sortBy('seq')->values();
        $index = is_scalar($leg_id) ? $legs->search(fn (TrnDinasDestinationModel $leg): bool => (string) $leg->id === (string) $leg_id) : false;
        if ($index === false) {
            return;
        }
        $booked = $legs->slice($index, $include_next ? 2 : 1)->contains(
            fn (TrnDinasDestinationModel $leg): bool => $leg->transports->concat($leg->hotels)->whereNull('canceled_at')->contains(
                fn (TrnDinasTransportModel|TrnDinasHotelModel $row): bool => $row->booking_at !== null
                    || $row->active_reschedule !== null
                    || $row->passengers->whereNotNull('issued_at')->isNotEmpty()
            )
        );
        if ($booked) {
            throw DinasRefusal::key('destination_locked_booked');
        }
    }

    private function change_destination(TrnDinasNewModel $trip, array $input): void
    {
        $id = $input['id'] ?? null;
        $leg = is_scalar($id) ? TrnDinasDestinationModel::where('id_dinas', $trip->id)->whereNull('canceled_at')->find($id) : null;
        if (! $leg) {
            throw DinasRefusal::key('destination_does_not_belong_to_this_trip');
        }
        $this->set_fields($leg, $input, ['destination_city', 'departure_date', 'return_date']);
        $this->check_leg($leg);
        $leg->save();
    }

    private function sync_route(TrnDinasNewModel $trip): void
    {
        $origin = $trip->origin_city;
        $legs = TrnDinasDestinationModel::where('id_dinas', $trip->id)->whereNull('canceled_at')->orderBy('seq')->get();
        foreach ($legs as $index => $leg) {
            $leg->origin_city = $origin;
            $leg->seq = $index + 1;
            $leg->save();
            $origin = $leg->destination_city;
        }
        if ($trip->route_type->must_return_to_origin && $legs->last()?->destination_city !== $trip->origin_city) {
            throw DinasRefusal::key('this_route_must_end_back_at_the_origin_city');
        }
    }

    // DELETE dinas_request/destination: cancels the leg and its rows, refused while one of them is booked (G2).
    public function delete_destination(Request $request): void
    {
        $leg = $this->child(TrnDinasDestinationModel::class, $request->input('id', ''), __('domain.destination_293d40'));
        $reason = $this->reason($request);

        $this->edit_trip($leg->id_dinas, function (TrnDinasNewModel $trip, string $user) use ($leg, $reason): void {
            $leg = $trip->destinations->firstWhere('id', $leg->id);
            $this->refuse_canceled($leg, __('domain.destination_b5c755'));
            $rows = $leg->transports->concat($leg->hotels)->whereNull('canceled_at');
            if ($rows->contains(fn (mixed $row): mixed => $row->booking_at)) {
                throw DinasRefusal::key('cancel_booking_before_removal', [], data: ['blockers' => (new DinasCancellationService())->blockers($trip)]);
            }
            $this->cancel($leg, $user, $reason);
            foreach ($rows as $row) {
                $this->cancel($row, $user, $reason);
            }
        }, __('domain.destination_canceled_73ace2'));
    }

    //### TRANSPORTS AND HOTELS ####
    // POST dinas_request/transport: id_destination, transport columns, passengers.
    public function insert_transport(Request $request): void
    {
        $this->insert_row($request, TrnDinasTransportModel::class, TrnDinasTransportPassengerModel::class, 'id_transport', __('domain.transport_added_0e6137'));
    }

    // PUT dinas_request/transport: id, transport columns, passengers (optional).
    public function update_transport(Request $request): void
    {
        $this->update_row($request, TrnDinasTransportModel::class, TrnDinasTransportPassengerModel::class, 'id_transport', __('domain.transport_6694ea'));
    }

    // DELETE dinas_request/transport: id, reason.
    public function delete_transport(Request $request): void
    {
        $this->delete_row($request, TrnDinasTransportModel::class, __('domain.transport_6694ea'));
    }

    public function insert_hotel(Request $request): void
    {
        $this->insert_row($request, TrnDinasHotelModel::class, TrnDinasHotelPassengerModel::class, 'id_hotel', __('domain.hotel_added_af0326'));
    }

    public function update_hotel(Request $request): void
    {
        $this->update_row($request, TrnDinasHotelModel::class, TrnDinasHotelPassengerModel::class, 'id_hotel', __('domain.hotel_8d53a3'));
    }

    public function delete_hotel(Request $request): void
    {
        $this->delete_row($request, TrnDinasHotelModel::class, __('domain.hotel_8d53a3'));
    }

    private function insert_row(Request $request, string $class, string $link_class, string $foreign_key, string $message): void
    {
        $leg = $this->child(TrnDinasDestinationModel::class, $request->input('id_destination', ''), __('domain.destination_293d40'));

        $this->edit_trip($leg->id_dinas, function (TrnDinasNewModel $trip, string $user) use ($request, $leg, $class, $link_class, $foreign_key): void {
            $this->refuse_canceled($trip->destinations->firstWhere('id', $leg->id), __('domain.destination_b5c755'));
            $row = new $class();
            $row->id_destination = $leg->id;
            $this->set_row($row, $request->all());
            $this->save_new($row, $user);
            $ids = $this->passenger_ids($request->input('passengers'), $this->passenger_refs($trip), $leg->seq);
            $this->link_passengers($row, $link_class, $foreign_key, $ids, $user);
        }, $message, requires_reapproval: false);
    }

    private function update_row(Request $request, string $class, string $link_class, string $foreign_key, string $label): void
    {
        $row = $this->child($class, $request->input('id', ''), ucfirst($label), 'leg');

        $this->edit_trip($row->leg->id_dinas, function (TrnDinasNewModel $trip, string $user) use ($request, $row, $class, $link_class, $foreign_key, $label): void {
            $row = $class::find($row->id);
            if ($row->booking_at) {
                $this->request_booked_change($row, $request, $trip, $user, $link_class, $foreign_key);

                return;
            }
            $this->refuse_unbookable($row, $label);
            $this->set_row($row, $request->all());
            $row->updated_by = $user;
            $row->save();
            if ($request->has('passengers')) {
                $ids = $this->passenger_ids($request->input('passengers'), $this->passenger_refs($trip), $trip->destinations->firstWhere('id', $row->id_destination)->seq);
                $this->link_passengers($row, $link_class, $foreign_key, $ids, $user);
            }
        }, __('domain.value_updated_664199', ['arg1' => (ucfirst($label))]), requires_reapproval: false);
    }

    private function request_booked_change(TrnDinasTransportModel|TrnDinasHotelModel $row, Request $request, TrnDinasNewModel $trip, string $user, string $linkClass, string $foreignKey): void
    {
        $service = new DinasRowChangeRequestService();
        (new DinasBookingRoundService())->refuse_offer_change($row);
        $input = array_replace($service->pending($row)?->requested_values ?? [], $request->all());
        $proposal = clone $row;
        $db = DB::connection('ess_transaction');
        // Savepoint validates the proposed graph through exactly the normal setters/rules,
        // then discards those temporary writes before storing a separate change request.
        $db->beginTransaction();
        try {
            $this->set_row($proposal, $input);
            $proposal->save();
            if (array_key_exists('passengers', $input)) {
                $refs = $this->passenger_refs($trip);
                $ids = $this->passenger_ids($input['passengers'], $refs, (int) $row->leg->seq);
                $this->link_passengers($proposal, $linkClass, $foreignKey, $ids, $user);
            }
            $this->checked_graph($trip->id);
            $values = array_intersect_key($proposal->getAttributes(), array_flip($proposal instanceof TrnDinasTransportModel ? self::TRANSPORT : self::HOTEL));
            if (isset($ids)) {
                $values['passengers'] = $ids;
            }
        } finally {
            $db->rollBack();
        }
        $service->request($row, $values, $user);
        app(DinasNotificationService::class)->changed($trip->id);
    }

    private function delete_row(Request $request, string $class, string $label): void
    {
        $row = $this->child($class, $request->input('id', ''), ucfirst($label), 'leg');
        $reason = $this->reason($request);

        $this->edit_trip($row->leg->id_dinas, function (TrnDinasNewModel $trip, string $user) use ($row, $class, $label, $reason): void {
            $row = $class::find($row->id);
            $this->refuse_unbookable($row, $label);
            $this->cancel($row, $user, $reason);
        }, __('domain.value_canceled_5ccab4', ['arg1' => (ucfirst($label))]), requires_reapproval: false);
    }

    //### CANCEL AND FINISH (not edits: no re-approval) ####
    // PATCH dinas_request/cancel: id, revision, reason. Files a cancellation request that the requester's superior decides.
    public function cancel_trip(Request $request): void
    {
        $by = (string) $this->getNik($request->bearerToken());
        $reason = $request->input('reason');
        /** @var ?TrnDinasCancellationModel $cancellation */
        $cancellation = null;

        $this->in_transaction(function () use ($request, $by, $reason, &$cancellation): void {
            $trip = $this->lock_trip($request->input('id', ''));
            if (! is_string($reason)) {
                throw DinasRefusal::key('reason_is_required_2');
            }
            $cancellation = (new DinasCancellationService())->request_trip($trip, $request->input('revision', ''), trim($reason), $by);
        }, __('domain.failed_to_update_business_trip_4024b5'));

        // After commit: a repeated identical submit returns the same pending request and mails the superior again.
        (new ApprovalEmailService())->send_dinas_cancellation($cancellation->id);
        $this->jsonTrue(['message' => 'Dinas cancellation request submitted', 'data' => $cancellation]);
    }

    // PATCH dinas_request/finish: id, actual_return_date (start_date..today). The requester or the employee.
    public function finish_trip(Request $request): void
    {
        $actual = trim((string) $request->input('actual_return_date', ''));
        $date = DateTime::createFromFormat('!Y-m-d', $actual);
        if (! $date || $date->format('Y-m-d') !== $actual) {
            $this->jsonFalse(DinasRefusal::key('actual_return_date_is_required_yyyy_mm_dd')->payload());
        }

        $user = (string) $this->getNik($request->bearerToken());
        $id_saved = '';
        $this->in_transaction(function () use ($request, $user, $actual, &$id_saved): void {
            $trip = $this->lock_trip($request->input('id', ''));
            (new DinasCancellationService())->refuse_if_cancellation_pending($trip);
            if ($error = $this->finish_refusal($trip, $user)) {
                throw $error;
            }
            if ($actual < $trip->start_date || $actual > Carbon::today()->format('Y-m-d')) {
                throw DinasRefusal::key('actual_return_date_must_be_between_the_start_date_and_today');
            }
            $trip->finished_at = Carbon::now();
            $trip->finished_by = $user;
            $trip->actual_return_date = $actual;
            $trip->updated_at = Carbon::now();
            $trip->updated_by = $user;
            $trip->save();
            (new DinasActivitySync())->sync($trip, $user);
            $id_saved = $trip->id;
        }, __('domain.failed_to_update_business_trip_4024b5'));

        $this->answer($id_saved, $user, __('domain.business_trip_finished_9254bc'));
    }

    //### HELPERS ####
    protected function edit_trip(mixed $id, callable $change, string $message, bool $requires_reapproval = true): void
    {
        $user = (string) $this->getNik(request()->bearerToken());

        $id_saved = '';
        $reapproval = false;
        $this->in_transaction(function () use ($id, $change, $user, $requires_reapproval, &$id_saved, &$reapproval): void {
            $trip = $this->lock_trip($id);
            $revision_before = (int) $trip->revision;
            (new DinasCancellationService())->refuse_if_cancellation_pending($trip);
            if ($error = $this->edit_refusal($trip, $user)) {
                throw $error;
            }
            $rounds = new DinasBookingRoundService();
            $this->original_row_dates = (new DinasRuleService())->preserved_date_windows($trip);
            $audit = app(DinasChangeLogService::class);
            $before_changes = $trip->ever_approved_final ? $audit->snapshot($trip) : null;
            $before_offers = $rounds->offer_inventory($trip);
            $dates = [$trip->start_date, $trip->end_date];
            $change($trip, $user);

            $trip = $this->checked_graph($trip->id);
            if ($dates !== [$trip->start_date, $trip->end_date] && ($error = (new DinasBlockService())->check($trip))) {
                throw $error;
            }
            $trip->updated_at = Carbon::now();
            $trip->updated_by = $user;
            $trip->save();
            $rounds->reconcile_offers($trip, $before_offers, $user);
            if ($requires_reapproval) {
                (new DinasApprovalService())->reset_for_reapproval($trip, $user);
            }
            if ($before_changes !== null) {
                $audit->record($trip, $before_changes, $user, $requires_reapproval);
                app(DinasNotificationService::class)->changed($trip->id);
            }
            (new DinasActivitySync())->sync($trip, $user);
            $id_saved = $trip->id;
            $reapproval = (int) $trip->revision !== $revision_before && ! $trip->approved_at;
        }, __('domain.failed_to_update_business_trip_4024b5'));

        // A5: the edit sent the trip back to the superior with a new revision, who gets a fresh email (the old links no longer match).
        if ($reapproval) {
            (new ApprovalEmailService())->send_dinas_superior($id_saved);
        }

        $this->answer($id_saved, $user, $message);
    }

    // A child row by id (outside the transaction, to find its trip), or a jsonFalse exit.
    protected function child(string $class, mixed $id, string $label, ?string $with = null): Model
    {
        if ($id === '' || $id === null) {
            $this->jsonFalse(DinasRefusal::key('id_is_required')->payload());
        }
        $row = $class::with($with ? [$with] : [])->where('id', $id)->first();
        if (! $row) {
            $this->jsonFalse(DinasRefusal::key('lookup_not_found', ['arg1' => ($label)])->payload());
        }

        return $row;
    }

    // Live passengers by id (as a string) plus "employee", for row passenger lists.
    private function passenger_refs(TrnDinasNewModel $trip): array
    {
        $live = $trip->passengers->whereNull('canceled_at');

        return $live->mapWithKeys(fn (mixed $p): mixed => [(string) $p->id => $p->id])->all()
            + ['employee' => $live->firstWhere('passenger_type', 'employee')?->id];
    }

    private function live_rows(TrnDinasNewModel $trip): Collection
    {
        return $trip->destinations->whereNull('canceled_at')->flatMap(fn (mixed $leg): mixed => $leg->transports->concat($leg->hotels))->whereNull('canceled_at');
    }

    private function set_row(TrnDinasTransportModel|TrnDinasHotelModel $row, array $input): void
    {
        $row instanceof TrnDinasTransportModel ? $this->set_transport($row, $input) : $this->set_hotel($row, $input);
    }

    // G2: booked rows are OM's.
    private function refuse_unbookable(TrnDinasTransportModel|TrnDinasHotelModel $row, string $label): void
    {
        $this->refuse_canceled($row, $label);
        if ($row->booking_at) {
            throw DinasRefusal::key('cancel_booking_before_change', [], data: ['id' => $row->id, 'id_round' => $row->id_current_booking_round]);
        }
    }

    protected function refuse_canceled(?Model $model, string $label): void
    {
        if (! $model || $model->canceled_at) {
            throw DinasRefusal::key('item_already_canceled', ['arg1' => ($label)]);
        }
    }

    protected function cancel(Model $model, string $user, ?string $reason): void
    {
        if ($model instanceof TrnDinasTransportModel || $model instanceof TrnDinasHotelModel) {
            (new DinasCancellationService())->refuse_removal($model, $user, $reason);
        }
        $model->canceled_at = Carbon::now();
        $model->canceled_by = $user;
        $model->canceled_reason = $reason;
        $model->updated_by = $user;
        $model->save();
    }

    protected function reason(Request $request): ?string
    {
        $reason = trim((string) $request->input('reason', ''));

        return $reason === '' ? null : $reason;
    }
}
