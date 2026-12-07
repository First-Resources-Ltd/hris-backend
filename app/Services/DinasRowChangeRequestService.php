<?php

// Keep in sync with api-employee-self-service/app/Services/DinasRowChangeRequestService.php

namespace App\Services;

use App\Models\TrnDinasHotelModel;
use App\Models\TrnDinasRowChangeRequestModel;
use App\Models\TrnDinasTransportModel;
use Carbon\Carbon;

/** Caller holds the trip then row lock. Requested values never overwrite the active booking. */
class DinasRowChangeRequestService
{
    public function pending(TrnDinasTransportModel|TrnDinasHotelModel $row): ?TrnDinasRowChangeRequestModel
    {
        return TrnDinasRowChangeRequestModel::where('pending_key', $this->key($row))->first();
    }

    private function key(TrnDinasTransportModel|TrnDinasHotelModel $row): string
    {
        return ($row instanceof TrnDinasTransportModel ? 'transport:' : 'hotel:').$row->id;
    }

    /** Null when nothing differs from the live booking and no change is pending, so a plain save does not block Issue. */
    public function request(TrnDinasTransportModel|TrnDinasHotelModel $row, array $input, string $by): ?TrnDinasRowChangeRequestModel
    {
        $trip = $row->leg->dinas;
        if ($trip->created_by !== $by || $trip->canceled_at || $trip->rejected_at || $trip->finished_at || $row->canceled_at || $row->leg->canceled_at || ! $row->booking_at) {
            throw DinasRefusal::key('only_the_requester_can_change_an_active_booked_item');
        }
        (new DinasCancellationService())->refuse_if_cancellation_pending($trip);
        $rounds = new DinasBookingRoundService();
        $rounds->refuse_offer_change($row);
        $round = $rounds->current_round($row);
        $pending = $this->pending($row);
        $before = $pending?->requested_values ?? [];
        $allowed = $row instanceof TrnDinasTransportModel
            ? ['kode_transport_type', 'is_extra', 'kode_operator_requested', 'operator_requested_text', 'origin_location', 'destination_location', 'origin_text', 'destination_text', 'departure_at', 'return_at', 'deskripsi', 'passengers']
            : ['kode_hotel', 'hotel_lainnya', 'breakfast_requested', 'smoking_requested', 'check_in', 'check_out', 'deskripsi', 'passengers'];
        $values = array_replace($before, array_intersect_key($input, array_flip($allowed)));
        if ($pending && (string) $pending->id_round !== (string) $round->id) {
            throw DinasRefusal::key('pending_booking_change_belongs_to_a_stale_round');
        }
        // What the booking has now, to compare with what is requested (plus any earlier pending request), so OM sees only real differences.
        $live = array_intersect_key($row->getAttributes(), array_flip($allowed));
        $live['passengers'] = $row->passengers->pluck('id_passenger')->all();
        if (! $pending && $this->comparable(array_replace($live, $values)) === $this->comparable($live)) {
            return null;
        }
        $pending ??= new TrnDinasRowChangeRequestModel();
        $pending->forceFill(['id_dinas' => $trip->id, 'item_type' => $row instanceof TrnDinasTransportModel ? 'transport' : 'hotel',
            'item_id' => $row->id, 'id_round' => $round->id, 'offer_version' => $round->offer_version,
            'pending_key' => $this->key($row), 'requested_values' => $values,
            'original_values' => $pending->original_values ?? $row->getAttributes(), 'status' => 'pending',
            'created_by' => $pending->created_by ?? $by, 'updated_by' => $by])->save();
        (new DinasChangeLogService())->record_item($trip, $pending->item_type, $row->id,
            $this->comparable(array_replace($live, $before)), $this->comparable(array_replace($live, $values)), $by, false, 'Requested change to Booked item');

        return $pending;
    }

    /** Same value, same form: numbers become text and passenger lists are sorted, so unchanged fields never look changed. */
    private function comparable(array $values): array
    {
        return array_map(function (mixed $value): mixed {
            if (is_array($value)) {
                $ids = array_map('strval', $value);
                sort($ids);

                return $ids;
            }

            return is_scalar($value) ? (string) $value : $value;
        }, $values);
    }

    public function refuse_if_pending(TrnDinasTransportModel|TrnDinasHotelModel $row): void
    {
        if ($this->pending($row)) {
            throw DinasRefusal::key('a_booking_change_is_pending_publish_and_confirm_the_updated');
        }
    }

    public function apply_to_offer(TrnDinasTransportModel|TrnDinasHotelModel $row, array $overrides, string $by): void
    {
        $request = $this->pending($row);
        if (! $request) {
            return;
        }
        (new DinasBookingRoundService())->expected($row, $request->id_round);
        $values = array_replace($request->requested_values, array_intersect_key($overrides, $request->requested_values));
        if (isset($values['passengers'])) {
            $ids = $values['passengers'];
            $row->passengers()->whereNotIn('id_passenger', $ids)->delete();
            $foreign = $row instanceof TrnDinasTransportModel ? 'id_transport' : 'id_hotel';
            foreach ($ids as $id) {
                if (! $row->passengers()->where('id_passenger', $id)->exists()) {
                    $link = $row->passengers()->getRelated()->newInstance();
                    $link->forceFill(['id_passenger' => $id, $foreign => $row->id, 'created_by' => $by])->save();
                }
            }
            unset($values['passengers']);
        }
        $row->forceFill($values);
        $row->updated_by = $by;
        $row->save();
        $request->forceFill(['status' => 'offered', 'pending_key' => null, 'decided_at' => Carbon::now(), 'decided_by' => $by, 'updated_by' => $by])->save();
    }

    public function close(TrnDinasTransportModel|TrnDinasHotelModel $row, string $by, string $reason): void
    {
        $trip = $row->leg->dinas;
        if ($trip->created_by !== $by) {
            (new DinasBookingService())->refuse_unless_om($by);
        }
        (new DinasBookingRoundService())->refuse_offer_change($row);
        $request = $this->pending($row);
        if (! $request || trim($reason) === '') {
            throw DinasRefusal::key('a_pending_booking_change_and_reason_are_required');
        }
        (new DinasBookingRoundService())->expected($row, $request->id_round);
        $request->forceFill(['status' => $trip->created_by === $by ? 'withdrawn' : 'declined', 'reason' => $reason, 'pending_key' => null, 'decided_at' => Carbon::now(), 'decided_by' => $by, 'updated_by' => $by])->save();
        (new DinasBookingRoundService())->publish_offer($row, $by, 'Original offer requires confirmation: '.$reason);
    }

    public function cancel_round(TrnDinasTransportModel|TrnDinasHotelModel $row, string $by): void
    {
        TrnDinasRowChangeRequestModel::where('pending_key', $this->key($row))->where('id_round', $row->id_current_booking_round)
            ->update(['pending_key' => null, 'status' => 'canceled', 'decided_at' => Carbon::now(), 'decided_by' => $by, 'updated_by' => $by]);
        $row->unsetRelation('pending_change');
    }
}
