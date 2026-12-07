<?php

// Real MariaDB concurrency rehearsal, dev only. Every committed fixture is removed in finally.
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (! in_array($app->environment(), ['local', 'lcoalhost', 'testing'], true)) {
    throw new RuntimeException('Development only');
}
use App\Models\TrnDinasBookingCancellationModel as BookingCancel;
use App\Models\TrnDinasBookingEventModel as Event;
use App\Models\TrnDinasBookingRoundModel as Round;
use App\Models\TrnDinasCancellationModel as TripCancel;
use App\Models\TrnDinasDestinationModel as Leg;
use App\Models\TrnDinasHotelModel as Hotel;
use App\Models\TrnDinasHotelPassengerModel as Link;
use App\Models\TrnDinasHotelRoomModel as Room;
use App\Models\TrnDinasNewModel as Trip;
use App\Models\TrnDinasPassengerModel as Passenger;
use App\Services\DinasBookingRoundService as Rounds;
use App\Services\DinasBookingService as Booking;
use App\Services\DinasCancellationService as Cancels;
use App\Services\DinasRefusal;
use Illuminate\Support\Facades\DB;

DB::setDefaultConnection('ess_transaction');
$by = '9900000001';
$requester = '2099999999';
if (($argv[1] ?? '') === 'worker') {
    $job = json_decode($argv[2], true, flags: JSON_THROW_ON_ERROR);
    try {
        $result = DB::connection('ess_transaction')->transaction(function () use ($job, $by, $requester) {
            $rounds = new Rounds();
            [$row, $trip] = $rounds->lock_booking(Hotel::class, $job['hotel']);
            usleep(150000);
            $cancels = new Cancels();
            if ($job['action'] !== 'approve') {
                $cancels->refuse_if_cancellation_pending($trip);
            }

            return match ($job['action']) {
                'gl' => (new Booking())->generate_gl($row, $trip, $by),
                'rooms' => (function () use ($row, $by) {
                    (new Booking())->ensure_rooms($row, $by);

                    return true;
                })(),
                'submit' => $cancels->request_trip($trip->load(\App\Services\DinasTripFormatter::DETAIL_WITH), $trip->revision, 'Race cancel', $requester)->id,
                'book' => (function () use ($row, $trip, $by) {
                    (new Booking())->refuse_unless_bookable($trip, $row);
                    (new Booking())->book($row, 'race-offer.pdf', $by);

                    return true;
                })(),
                'rebook' => (function () use ($row, $trip, $job, $rounds, $by) {
                    if ($trip->canceled_at) {
                        throw new DinasRefusal('Trip canceled');
                    }

                    return $rounds->rebook($row, $job['round'], 'Race rebook', $by)->id;
                })(),
                'approve' => $cancels->decide_trip($trip->load(\App\Services\DinasTripFormatter::DETAIL_WITH), TripCancel::where('id', $job['request'])->lockForUpdate()->firstOrFail(), $trip->revision, true, null, $by)->id,
                'confirm' => $rounds->confirm($row, $job['round'], 1, true, null, $by)->id,
                'replace' => (function () use ($row, $rounds, $by, $job) {
                    $rounds->quote_prices($row, [['id' => $job['link'], 'harga' => 260000]], $by);
                    $rounds->publish_offer($row, $by, 'Race replacement');

                    return true;
                })(),
                'complete' => $cancels->complete_booking_cancellation(BookingCancel::where('id', $job['request'])->lockForUpdate()->firstOrFail(), 'Supplier done', $by)->id,
                'issue' => (function () use ($row, $rounds, $by, $job) {
                    $link = Link::findOrFail($job['link']);
                    $link->setRelation('hotel', $row);
                    $rounds->refuse_unless_confirmed($row, $job['round'], 1, $link, 250000);
                    (new Booking())->issue($link, 'nomor_booking', 'RACE', 250000, 'race-ticket.pdf', $by);

                    return true;
                })(),
            };
        });
        echo json_encode(['success' => true, 'result' => $result]);
    } catch (DinasRefusal $e) {
        echo json_encode(['success' => false, 'refusal' => $e->getMessage()]);
    } catch (Throwable $e) {
        echo json_encode(['error' => get_class($e).': '.$e->getMessage()]);
        exit(1);
    }
    exit;
}

$recover = ($argv[1] ?? '') === 'recover';
$trips = $recover ? Trip::where('id', 'like', 'BRACE%')
    ->whereHas('passengers', fn ($q) => $q->where('guest_name', 'Release B race fixture'))->pluck('id')->all() : [];
$seat = null;
function fixture(bool $typed = false): array
{
    global $trips, $by, $requester;
    $trip = Trip::firstOrFail()->replicate();
    $trip->id = 'BRACE'.bin2hex(random_bytes(6));
    $trip->nik = $by;
    $trip->created_by = $requester;
    $trip->kode_candidate = null;
    $trip->employee_travels = 0;
    $trip->start_date = '2027-12-01';
    $trip->end_date = '2027-12-02';
    $trip->activity_start = null;
    $trip->activity_end = null;
    $trip->canceled_at = null;
    $trip->rejected_at = null;
    $trip->finished_at = null;
    $trip->approved_final_at = now();
    $trip->kode_perusahaan = \App\Models\PerusahaanModel::whereNotNull('inisial')->where('inisial', '<>', '')->value('kode');
    $trip->save();
    $trips[] = $trip->id;
    $leg = new Leg();
    $leg->id_dinas = $trip->id;
    $leg->seq = 1;
    $leg->origin_city = $trip->origin_city;
    $leg->destination_city = $trip->origin_city;
    $leg->departure_date = '2027-12-01';
    $leg->save();
    $hotel = new Hotel();
    $hotel->id_destination = $leg->id;
    $hotel->jumlah_kamar = $typed ? 1 : 2;
    $hotel->check_in = '2027-12-01';
    $hotel->check_out = '2027-12-02';
    $hotel->save();
    $passenger = new Passenger();
    $passenger->id_dinas = $trip->id;
    $passenger->passenger_type = 'guest';
    $passenger->guest_name = 'Release B race fixture';
    $passenger->save();
    $link = new Link();
    $link->id_hotel = $hotel->id;
    $link->id_passenger = $passenger->id;
    $link->harga = 250000;
    $link->save();
    if ($typed) {
        $room = new Room();
        $room->id_hotel = $hotel->id;
        $room->kode_room_type = \App\Models\MstDinasRoomTypeModel::where('active', 1)->value('kode');
        $room->save();
    }

    return [$trip, $hotel, $link];
}
function race(array $a, array $b): array
{
    $processes = [];
    foreach ([$a, $b] as $job) {
        $process = proc_open([PHP_BINARY, __FILE__, 'worker', json_encode($job)], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (! is_resource($process)) {
            throw new RuntimeException('Could not start worker');
        }
        fclose($pipes[0]);
        $processes[] = [$process, $pipes];
    }
    $results = [];
    foreach ($processes as [$process, $pipes]) {
        $out = stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($process);
        $value = json_decode($out, true);
        if ($code !== 0 || ! is_array($value) || isset($value['error'])) {
            throw new RuntimeException('Race worker failed: '.$out.$err);
        }
        $results[] = $value;
    }

    return $results;
}
function check(bool $ok, string $name): void
{
    if (! $ok) {
        throw new RuntimeException('FAIL '.$name);
    }
    echo 'PASS '.$name."\n";
}

if (($argv[1] ?? '') === 'helpers') {
    return;
}

try {
    if (! $recover) {
        $seat = new \App\Models\DinasOmAssignmentModel();
        $seat->id_so_detail = 47;
        $seat->nik = $by;
        $seat->start_date = '2026-01-01';
        $seat->save();
        [$t1, $h1] = fixture(true);
        [$t2, $h2] = fixture(true);
        $result = race(['action' => 'gl', 'hotel' => $h1->id], ['action' => 'gl', 'hotel' => $h2->id]);
        check($result[0]['success'] && $result[1]['success'] && $result[0]['result']['no_gl'] !== $result[1]['result']['no_gl'], 'parallel first GL allocations are distinct');
        [$trip, $hotel] = fixture();
        race(['action' => 'rooms', 'hotel' => $hotel->id], ['action' => 'rooms', 'hotel' => $hotel->id]);
        check($hotel->rooms()->count() === 2, 'duplicate room initialization creates exactly requested count');
        [$trip, $hotel] = fixture();
        $result = race(['action' => 'submit', 'hotel' => $hotel->id], ['action' => 'book', 'hotel' => $hotel->id]);
        check((int) $result[0]['success'] + (int) $result[1]['success'] === 1, 'trip cancellation submission versus book serializes');
        [$trip, $hotel] = fixture();
        $rounds = new Rounds();
        (new Booking())->book($hotel, 'race-offer.pdf', $by);
        $round = $rounds->current_round($hotel);
        $round->canceled_at = now();
        $round->save();
        $rounds->project($hotel, $round);
        $request = (new Cancels())->request_trip($trip->load(\App\Services\DinasTripFormatter::DETAIL_WITH), $trip->revision, 'Race cancel', $requester);
        $result = race(['action' => 'approve', 'hotel' => $hotel->id, 'request' => $request->id], ['action' => 'rebook', 'hotel' => $hotel->id, 'round' => $round->id]);
        check($result[0]['success'] && ! $result[1]['success'] && $trip->fresh()->canceled_at !== null && $hotel->rounds()->count() === 1, 'approval versus rebook preserves freeze and cancellation');
        [$trip, $hotel, $link] = fixture();
        (new Booking())->book($hotel, 'race-offer.pdf', $by);
        $round = $rounds->current_round($hotel);
        race(['action' => 'confirm', 'hotel' => $hotel->id, 'round' => $round->id], ['action' => 'replace', 'hotel' => $hotel->id, 'link' => $link->id]);
        check($round->fresh()->offer_version === 2 && $round->fresh()->confirmation_status === 'pending', 'confirmation versus replacement cannot accept new offer with old version');
        [$trip, $hotel, $link] = fixture();
        (new Booking())->book($hotel, 'race-offer.pdf', $by);
        $round = $rounds->current_round($hotel);
        $rounds->confirm($hotel, $round->id, 1, true, null, $by);
        $request = (new Cancels())->request_booking_cancellation($round, 'Race cancel', $by);
        $result = race(['action' => 'issue', 'hotel' => $hotel->id, 'round' => $round->id, 'link' => $link->id], ['action' => 'complete', 'hotel' => $hotel->id, 'request' => $request->id]);
        check(! $result[0]['success'] && $result[1]['success'] && $link->fresh()->issued_at === null && $round->fresh()->canceled_at !== null, 'issue versus supplier cancellation completion cannot issue canceled booking');
    }
} finally {
    foreach ($trips as $id) {
        DB::connection('ess_transaction')->transaction(function () use ($id) {
            $ids = Round::where('id_dinas', $id)->pluck('id');
            Event::whereIn('id_round', $ids)->delete();
            BookingCancel::whereIn('id_round', $ids)->delete();
            TripCancel::where('id_dinas', $id)->delete();
            $hotels = Hotel::whereHas('leg', fn ($q) => $q->where('id_dinas', $id))->pluck('id');
            Hotel::whereIn('id', $hotels)->update(['id_current_booking_round' => null]);
            Round::where('id_dinas', $id)->delete();
            $hotels = Hotel::whereHas('leg', fn ($q) => $q->where('id_dinas', $id))->pluck('id');
            Room::whereIn('id_hotel', $hotels)->delete();
            Link::whereIn('id_hotel', $hotels)->delete();
            Hotel::whereIn('id', $hotels)->delete();
            Passenger::where('id_dinas', $id)->delete();
            Leg::where('id_dinas', $id)->delete();
            Trip::where('id', $id)->delete();
        });
    }
    $seat?->delete();
    if ($recover && isset($argv[2]) && ctype_digit($argv[2])) {
        // Explicit orphan seat ID from an interrupted rehearsal, verified against the fixture's full identity.
        \App\Models\DinasOmAssignmentModel::where('id', $argv[2])->where('id_so_detail', 47)
            ->where('nik', $by)->where('start_date', '2026-01-01')->delete();
    }
    echo "Race fixtures and temporary OM seat removed; consumed GL numbers remain consumed.\n";
}
