<?php

namespace App\Http\Controllers;

use App\Models\ActivityModel;
use App\Models\HotelModel;
use App\Models\KotaModel;
use App\Models\TrnActivityModel;
use App\Models\TrnAkomodasiModel;
use App\Models\TrnCutiDetailModel;
use App\Models\TrnDinasModel;
use App\Models\TrnIzinDetailModel;
use App\Models\TrnTransportModel;
use App\Models\User;
use App\Services\LeaveSaldoService;
use App\Services\TransactionNotificationService;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Doctrine\DBAL\Types\JsonType;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Throwable;

class DinasController extends BaseController
{
    // The old create endpoints are closed since the new dinas flow (dinas_request) took over; lists, cancel and approval of old trips keep working.
    private function closed_for_new_flow(): void
    {
        $res["message"] = __('domain.this_feature_has_moved_to_the_new_business_trip_request_please_update_the_ap_efc4e6');
        $this->jsonFalse($res);
    }

    public function create_dinas(Request $request)
    {
        $this->closed_for_new_flow();
        $validated = Validator::make($request->all(), [
            "dinas.tujuan_dinas" => "required",
            "dinas.start_date" => "required",
            "dinas.end_date" => "required",
            "transport" => "nullable",
            "transport.*.jenis_transport" => "required_with:transport",
            "transport.*.departure_date" => "required_with:transport",
            "transport.*.departure_city" => "required_with:transport",
            "transport.*.arrival_city" => "required_with:transport",
            "akomodasi" => "nullable",
            "akomodasi.*.start_date" => "required_with:akomodasi",
            "akomodasi.*.end_date" => "required_with:akomodasi"
        ], [
            "dinas.tujuan_dinas.required" => __('request_messages.business_trip_reason_must_be_inserted_9d3baa'),
            "dinas.start_date.required" => __('request_messages.business_trip_start_date_must_be_inserted_f727d8'),
            "dinas.end_date.required" => __('request_messages.business_trip_end_date_must_be_inserted_76e0f5'),
            "transport.*.jenis_transport.required" => __('request_messages.transport_type_must_be_inserted_730d1d'),
            "transport.*.departure_date.required" => __('request_messages.departure_date_must_be_inserted_ce397e'),
            "transport.*.departure_city.required" => __('request_messages.departure_city_must_be_inserted_e860de'),
            "transport.*.arrival_city.required" => __('request_messages.arrival_city_must_be_inserted_f61ff3'),
            "akomodasi.*.start_date.required_with" => __('request_messages.start_e4bb9f'),
            "akomodasi.*.end_date.required_with" => __('request_messages.required_d0a363')
        ]);

        if ($validated->fails()) {
            return response()->json([
                "success" => false,
                "message" => __('domain.validation_error_2aa2d0'),
                "errors" => $validated->errors()
            ], 422);
        }
        
        $input = $request->all();
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $dinas_input = $input["dinas"];
        $transport_input = $input["transport"];
        $akomodasi_input = $input["akomodasi"];

        $start = Carbon::parse($dinas_input["start_date"]);
        $end   = Carbon::parse($dinas_input["end_date"]);

        $period = CarbonPeriod::create($start, $end);

        $date = collect(iterator_to_array($period))->map(fn(Carbon $date) => $date->format('Y-m-d'))->toArray();

        // Cuti yang masih aktif (pending / approved, tidak ditolak atau dibatalkan) di tanggal perjalanan
        $trn_cuti_detail_check = TrnCutiDetailModel::with(['cuti', 'activity'])->whereIn('date', $date)->whereHas('cuti', function ($query) use ($nik) {
            $query->where('nik', $nik)->whereNull("rejected_at")->whereNull("canceled_at");
        })->get();

        // Dinas lain yang masih aktif dan beririsan dengan tanggal perjalanan (termasuk yang seluruhnya ada di dalamnya)
        $trn_dinas_check = TrnDinasModel::whereNull('rejected_at')->whereNull('canceled_at')->where('nik', $nik)
            ->where("start_date", "<=", $date[count($date) - 1])->where("end_date", ">=", $date[0])->get();

        // Satu pesan untuk semua yang sudah ada di tanggal perjalanan: cuti dan dinas lain
        $conflict = $this->conflict_message(collect()
            ->concat($trn_cuti_detail_check->map(fn($d) => ["name" => $d->activity?->nama ?? "Leave", "dates" => [$d->date], "status" => LeaveSaldoService::status($d->cuti)]))
            ->concat($trn_dinas_check->map(fn($d) => [
                "name" => "business trip \"" . trim((string) $d->tujuan_dinas) . "\"",
                "dates" => collect(CarbonPeriod::create($d->start_date, $d->end_date))->map(fn($day) => $day->format('Y-m-d'))->all(),
                "status" => isset($d->approved_at) ? "Approved" : "Pending"
            ])));

        if (isset($conflict)) {
            $res["message"] = $conflict;
            $this->jsonFalse($res);
        }

        try {
            DB::beginTransaction();

            // Dinas
            $generate_id_dinas = DB::connection('ess_transaction')->select("SELECT generate_id_dinas() as id");
			if (count($generate_id_dinas) !== 1 || !$generate_id_dinas[0]->id) {
				DB::rollBack();
				return $this->jsonFalseNew(__('domain.fail_generate_id_for_business_trip_please_contract_hris_for_more_information_98ef05'));
			}
            $dinas = new TrnDinasModel();
            $dinas->id = $generate_id_dinas[0]->id;
            $activity = ActivityModel::where('kategori', 'dinas')->where('is_claim_dinas', 1)->first();
            if (!isset($activity)) {
                $res["message"] = __('domain.activity_not_found_please_contact_hris_for_more_information_aadd6f');
                $this->jsonFalse($res);
            }
            $dinas->kode_activity = $activity->kode;
            $dinas->nik = $nik;
            $dinas->tujuan_dinas = $dinas_input["tujuan_dinas"];
            $dinas->start_date = $dinas_input["start_date"];
            $dinas->end_date = $dinas_input["end_date"];
            $dinas->deskripsi = $dinas_input["deskripsi"];
            $dinas->created_at = Carbon::now();
            $dinas->updated_at = Carbon::now();
            $dinas->created_by = $nik;
            $dinas->updated_by = $nik;
            $dinas->save();

            // Transport
            if (isset($transport_input)) {
                $last_city = null;
                $depart_city = null;
                $depart_date = null;
                usort($transport_input, function ($a, $b) {
                    return Carbon::parse($a["departure_date"]) <=> Carbon::parse($b["departure_date"]);
                });

                foreach ($transport_input as $t_index => $t_input) {
                    $generate_id_transport = DB::connection('ess_transaction')->select("SELECT generate_id_transport(" . ($t_index + 1) . ") as id");
                    if (count($generate_id_transport) !== 1 || !$generate_id_transport[0]->id) {
                        DB::rollBack();
                        $res["message"] = __('domain.fail_generate_id_for_transport_please_contract_hris_for_more_information_dffc59');
                        return $this->jsonFalse($res);
                    }
                    $transport = new TrnTransportModel();
                    $transport->id = $generate_id_transport[0]->id;
                    $transport->id_dinas = $generate_id_dinas[0]->id;
                    $transport->nik = $nik;
                    $transport->jenis_transport = $t_input["jenis_transport"];
                    if (Carbon::parse($dinas_input["start_date"])->gt(Carbon::parse($t_input["departure_date"]))) {
                        DB::rollback();
                        $res["message"] = __('domain.transport_departure_date_is_earlier_than_business_trip_start_date_5e8076');
                        $this->jsonFalse($res);
                    }
                    $transport->departure_date = $t_input["departure_date"];

                    if (isset($last_city) && $last_city != $t_input["departure_city"]) {
                        DB::rollBack();
                        $res["message"] = __('domain.city_must_be_the_same_as_last_transport_input_f8deca');
                        $this->jsonFalse($res);
                    }

                    $departure_city = KotaModel::where('kode', $t_input["departure_city"])->first();
                    if (!isset($departure_city)) {
                        DB::rollBack();
                        $res["message"] = __('domain.departure_city_not_found_20089d');
                        $this->jsonFalse($res);
                    }
                    if (isset($depart_city) && isset($depart_date) && $depart_city == $departure_city->kode && Carbon::parse($depart_date)->format('Y-m-d') && Carbon::parse($t_input["departure_date"])->format('Y-m-d')) {
                        $res["message"] = __('domain.transport_has_been_added_please_insert_different_city_or_date_316735');
                        $this->jsonFalse($res);
                    }
                    $transport->departure_city = $departure_city->kode;

                    $depart_city = $departure_city->kode;
                    $depart_date = $t_input["departure_date"];

                    $arrival_city = KotaModel::where('kode', $t_input["arrival_city"])->first();
                    if (!isset($arrival_city)) {
                        DB::rollBack();
                        $res["message"] = __('domain.arrival_city_not_found_4c2b6f');
                        $this->jsonFalse($res);
                    }
                    $last_city = $arrival_city->kode;
                    $transport->arrival_city = $arrival_city->kode;
                    $transport->deskripsi = $t_input["deskripsi"];
                    $transport->created_at = Carbon::now();
                    $transport->updated_at = Carbon::now();
                    $transport->created_by = $nik;
                    $transport->updated_by = $nik;
                    $transport->save();
                }
            }
        
            // Akomodasi
            if (isset($akomodasi_input)) {
                 
                $dinas_start_date = Carbon::parse($dinas->start_date);
                $dinas_end_date = Carbon::parse($dinas->end_date);

                foreach ($akomodasi_input as $a_index => $a_input) {
                    $input_start_date = Carbon::parse($a_input["start_date"]);
                    $input_end_date = Carbon::parse($a_input["end_date"]);

                    if (!($dinas_start_date->lte($input_start_date) && $dinas_end_date->gte($input_start_date) || $dinas_start_date->lte($input_end_date) && $dinas_end_date->gte($input_end_date))) {
                        DB::rollBack();
                        $res["message"] = __('domain.accomodation_outside_of_business_trip_date_range_7dd699');
                        $this->jsonFalse($res);
                    }

                    $generate_id_akomodasi = DB::connection('ess_transaction')->select("SELECT generate_id_akomodasi(". ($a_index + 1) .") as id");
                    if (count($generate_id_akomodasi) !== 1 || !$generate_id_akomodasi[0]->id) {
                        DB::rollBack();
                        $res["message"] = __('domain.fail_generate_id_for_accomodation_please_contract_hris_for_more_information_adc227');
                        return $this->jsonFalse($res);
                    }
                    $akomodasi = new TrnAkomodasiModel();
                    $akomodasi->id = $generate_id_akomodasi[0]->id;
                    $akomodasi->id_dinas = $generate_id_dinas[0]->id;
                    if (isset($a_input["kode_hotel"])) {
                        $hotel = HotelModel::where('kode', $a_input["kode_hotel"])->first();
                        if (!isset($hotel)) {
                            DB::rollBack();
                            $res["message"] = __('domain.hotel_not_found_396112');
                            $this->jsonFalse($res);
                        }
                        $akomodasi->kode_hotel = $hotel->kode;
                    }
                    $akomodasi->nik = $nik;
                    if (isset($a_input["kode_hotel"])) {
                        $hotel = HotelModel::where('kode', $a_input["kode_hotel"])->first();
                        if (!isset($hotel)) {
                            DB::rollBack();
                            $res["message"] = __('domain.hotel_not_found_396112');
                            $this->jsonFalse($res);
                        }

                        $akomodasi->kode_hotel = $hotel->kode;
                    }
                    $akomodasi->start_date = $a_input["start_date"];
                    $akomodasi->end_date = $a_input["end_date"];
                    $akomodasi->deskripsi = $a_input["deskripsi"];
                    $akomodasi->hotel_lainnya = $a_input["hotel_lainnya"];
                    $akomodasi->created_at = Carbon::now();
                    $akomodasi->updated_at = Carbon::now();
                    $akomodasi->created_by = $nik;
                    $akomodasi->updated_by = $nik;
                    $akomodasi->save();
                }
            }

            DB::commit();

        } catch (Exception $e) {
            DB::rollBack();
            $res["message"] = __('domain.there_s_an_error_inserting_business_trip_8940d3');
            $this->jsonFalse($res);
        }

        app(TransactionNotificationService::class)->submitted('dinas', $dinas, (string)$nik);

        $res["message"] = __('domain.business_trip_created_2dcea5');
        $this->jsonTrue($res);
    }

    public function create_transport(Request $request)
    {
        $this->closed_for_new_flow();
        $validated = Validator::make($request->all(), [
            "jenis_transport" => "required:transport",
            "departure_date" => "required:transport",
            "departure_city" => "required:transport",
            "arrival_city" => "required:transport",
        ], [
            "jenis_transport.required" => __('request_messages.transport_type_must_be_inserted_730d1d'),
            "departure_date.required" => __('request_messages.departure_date_must_be_inserted_ce397e'),
            "departure_city.required" => __('request_messages.departure_city_must_be_inserted_e860de'),
            "arrival_city.required" => __('request_messages.arrival_city_must_be_inserted_f61ff3'),
        ]);

        if ($validated->fails()) {
            return response()->json([
                "success" => false,
                "message" => __('domain.validation_error_2aa2d0'),
                "errors" => $validated->errors()
            ], 422);
        };

        $input = $request->all();
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $transport = TrnTransportModel::whereNull('canceled_at')->where('nik', $nik)->where('id_dinas', $input["id_dinas"])->whereDate('departure_date', Carbon::parse($input["departure_date"])->format('Y-m-d'))
        ->where('departure_city', $input["departure_city"])->first();
        if (isset($transport)) {
            $res["message"] = __('domain.transport_has_been_added_please_insert_different_city_or_date_316735');
            $this->jsonFalse($res);
        }

        $transport = new TrnTransportModel();
        $generate_id_transport = DB::connection('ess_transaction')->select("SELECT generate_id_transport(1) as id");
        if (count($generate_id_transport) !== 1 || !$generate_id_transport[0]->id) {
            DB::rollBack();
            $res["message"] = __('domain.fail_generate_id_for_transport_please_contract_hris_for_more_information_dffc59');
            return $this->jsonFalse($res);
        }
        $transport->id = $generate_id_transport[0]->id;
        if (isset($input["id_dinas"])) {
            $dinas = TrnDinasModel::where('id', $input["id_dinas"])->first();
            if (!isset($dinas)) {
                $res["message"] = __('domain.invalid_business_trip_aac9c1');
                $this->jsonFalse($res);
            }
        }
        $transport->id_dinas = $input["id_dinas"];
        $transport->nik = $nik;
        $transport->jenis_transport = $input["jenis_transport"];
        if (isset($input["id_dinas"]) && Carbon::parse($dinas->start_date)->gt(Carbon::parse($input["departure_date"]))) {
            $res["message"] = __('domain.transport_departure_date_is_earlier_than_business_trip_start_date_5e8076');
            $this->jsonFalse($res);
        }
        $transport->departure_date = $input["departure_date"];

        $departure_city = KotaModel::where('kode', $input["departure_city"])->first();
        if (!isset($departure_city)) {
            $res["message"] = __('domain.departure_city_not_found_20089d');
            $this->jsonFalse($res);
        }
        $transport->departure_city = $departure_city->kode;

        $arrival_city = KotaModel::where('kode', $input["arrival_city"])->first();
        if (!isset($arrival_city)) {
            $res["message"] = __('domain.arrival_city_not_found_4c2b6f');
            $this->jsonFalse($res);
        }
        $transport->arrival_city = $arrival_city->kode;
        $transport->deskripsi = $input["deskripsi"];
        $transport->created_at = Carbon::now();
        $transport->updated_at = Carbon::now();
        $transport->created_by = $nik;
        $transport->updated_by = $nik;
        $transport->save();

        $res["message"] = __('domain.successfully_created_transport_b0497b');
        $this->jsonTrue($res);
    }

    public function create_akomodasi(Request $request)
    {
        $this->closed_for_new_flow();
        $validated = Validator::make($request->all(), [
            "akomodasi.start_date" => "required_with:akomodasi",
            "akomodasi.end_date" => "required_with:akomodasi"
        ], [
            "akomodasi.start_date.required_with" => __('request_messages.start_e4bb9f'),
            "akomodasi.end_date.required_with" => __('request_messages.required_d0a363')
        ]);

        if ($validated->fails()) {
            return response()->json([
                "success" => false,
                "message" => __('domain.validation_error_2aa2d0'),
                "errors" => $validated->errors()
            ], 422);
        }

        $input = $request->all();
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $akomodasi = TrnAkomodasiModel::whereNull('rejected_at')->whereNull('canceled_at')->where('nik', $nik)->where(function ($query) use ($input) {
            $query->where(function ($query) use ($input) {
                $query->where('start_date', '<=', $input["start_date"])->where('end_date', '>', $input["start_date"]);
            })->orWhere(function ($query) use ($input) {
                $query->where('start_date', '<', $input["end_date"])->where('end_date', '>=', $input["end_date"]);
            });
        })->first();
        
        if (isset($akomodasi)) {
            $res["message"] = __('domain.accomodation_has_been_added_please_remove_accomodation_with_between_value_va_162959', ['arg1' => ($input["start_date"]), 'arg2' => ($input["end_date"])]);
            $this->jsonFalse($res);
        }

        $trn_dinas = TrnDinasModel::where('id', $input["id_dinas"])->first();
        if (!isset($trn_dinas)) {
            $res["message"] = __('domain.business_trip_not_found_dc56b4');
            $this->jsonFalse($res);
        }

        $dinas_start_date = Carbon::parse($trn_dinas->start_date);
        $dinas_end_date = Carbon::parse($trn_dinas->end_date);

        $input_start_date = Carbon::parse($input["start_date"]);
        $input_end_date = Carbon::parse($input["end_date"]);

        if (!($dinas_start_date->lte($input_start_date) && $dinas_end_date->gte($input_start_date) || $dinas_start_date->lte($input_end_date) && $dinas_end_date->gte($input_end_date))) {
            $res["message"] = __('domain.accomodation_outside_of_business_trip_date_range_7dd699');
            $this->jsonFalse($res);
        }

        $akomodasi = new TrnAkomodasiModel();
        $generate_id_akomodasi = DB::connection('ess_transaction')->select("SELECT generate_id_akomodasi(1) as id");
        if (count($generate_id_akomodasi) !== 1 || !$generate_id_akomodasi[0]->id) {
            DB::rollBack();
            $res["message"] = __('domain.fail_generate_id_for_accomodation_please_contract_hris_for_more_information_adc227');
            return $this->jsonFalse($res);
        }
        $akomodasi->id = $generate_id_akomodasi[0]->id;
        $akomodasi->nik = $nik;
        $akomodasi->id_dinas = $input["id_dinas"];
        if (isset($input["kode_hotel"])) {
            $hotel = HotelModel::where('kode', $input["kode_hotel"])->first();
            if (!isset($hotel)) {
                DB::rollBack();
                $res["message"] = __('domain.hotel_not_found_396112');
                $this->jsonFalse($res);
            }
            $akomodasi->kode_hotel = $hotel->kode;
        }
        $akomodasi->deskripsi = $input["deskripsi"];
        $akomodasi->hotel_lainnya = $input["hotel_lainnya"];
        $akomodasi->start_date = $input["start_date"];
        $akomodasi->end_date = $input["end_date"];
        $akomodasi->created_at = Carbon::now();
        $akomodasi->updated_at = Carbon::now();
        $akomodasi->created_by = $nik;
        $akomodasi->updated_by = $nik;
        $akomodasi->save();

        $res["message"] = __('domain.successfully_created_akomodasi_04bac1');
        $this->jsonTrue($res);
    }

    public function get_dinas(Request $request)
    {
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $trn_dinas = TrnDinasModel::with([
            'transport' => function ($query) {
                $query->with([
                    'arrival',
                    'departure'
                ]);
            },
            'akomodasi'
        ])->with('activity')->where('nik', $nik)->get();

        // Siapa yang approve / reject (atasan)
        $dinas_by = ['approved_by', 'rejected_by'];
        $names = $this->names_by($trn_dinas, $dinas_by);

        $trn_dinas = $trn_dinas->map(function ($item) use ($dinas_by, $names) {

            $status = "Pending";

            if (isset($item->canceled_at)) {
                $status = "Canceled";
            }
            else if (isset($item->rejected_at)) {
                $status = "Rejected";
            }
            else if (isset($item->approved_at)) {
                $status = "Approved";
            }

            $city = null;

            foreach ($item->transport as $index => $transport) {
                if ($index == 0) {
                    $city = $transport->departure->nama . " - " . $transport->arrival->nama;
                }
                else {
                    $city = $city . " - " . $transport->arrival->nama;
                }
            }

            return [
                "id" => (string) $item->id,
                "nik" => $item->nik,
                "tujuan_dinas" => $item->tujuan_dinas,
                "kota_destinasi" => $city,
                "activity_name" => $item->activity->nama,
                "start_date" => $item->start_date,
                "end_date" => $item->end_date,
                "deskripsi" => $item->deskripsi,
                "status" => $status,
                "is_transport" => count($item->transport) > 0 ? true : false,
                "is_akomodasi" => count($item->akomodasi) > 0 ? true : false,
                "rejected_reason" => $item->rejected_reason,
                "canceled_reason" => $item->canceled_reason,
                "approved_at" => $item->approved_at,
                "rejected_at" => $item->rejected_at,
                ...$this->by_names($item, $dinas_by, $names)
            ];

        });

        $res["data"] = $trn_dinas;
        $this->jsonTrue($res);
    }

    public function get_dinas_aktif(Request $request)
    {
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $dinas = TrnDinasModel::with([
            'transport' => function ($query) {
                $query->with([
                    'arrival',
                    'departure'
                ]);
            },
            'activity'
        ])
        ->where('nik', $nik)->whereNull('rejected_at')->whereNull('canceled_at')->where('end_date', '>', Carbon::now()->format('Y-m-d'))->get()->map(function ($item) {
            $status = "Pending";

            if (isset($item->canceled_at)) {
                $status = "Canceled";
            }
            else if (isset($item->rejected_at)) {
                $status = "Rejected";
            }
            else if (isset($item->approved_at)) {
                $status = "Approved";
            }

            $city = null;

            foreach ($item->transport as $index => $transport) {
                if ($index == 0) {
                    $city = $transport->departure->nama . " - " . $transport->arrival->nama;
                }
                else {
                    $city = $city . " - " . $transport->arrival->nama;
                }
            }

            return [
                "id" => (string) $item->id,
                "nik" => $item->nik,
                "tujuan_dinas" => $item->tujuan_dinas,
                "kota_destinasi" => $city,
                "kota_tujuan" => $this->destination_cities($item->transport),
                "activity_name" => $item->activity->nama,
                "start_date" => $item->start_date,
                "end_date" => $item->end_date,
                "deskripsi" => $item->deskripsi,
                "status" => $status,
                "rejected_reason" => $item->rejected_reason,
                "canceled_reason" => $item->canceled_reason
            ];   
        });

        $res["data"] = $dinas;
        $this->jsonTrue($res);

    }

    /// Kota tujuan perjalanan untuk saring hotel partner: kota tiba tiap leg (urut keberangkatan),
    /// tanpa kota asal (leg pulang round/multi trip) dan tanpa duplikat.
    private function destination_cities($transports)
    {
        $legs = collect($transports)->whereNull('canceled_at')->sortBy(function ($t) {
            return [$t->departure_date, $t->created_at];
        })->values();

        if ($legs->isEmpty()) {
            return [];
        }

        $origin = $legs->first()->departure_city;

        return $legs->filter(function ($t) use ($origin) {
            return $t->arrival_city != $origin;
        })->unique('arrival_city')->map(function ($t) {
            return [
                "kode" => $t->arrival_city,
                "nama" => optional($t->arrival)->nama,
            ];
        })->values();
    }

    public function get_transport(Request $request)
    {
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $trn_transport = TrnTransportModel::where('nik', $nik)->get();
        // HR yang booking dan issue tiket
        $names = $this->names_by($trn_transport, ['booking_by', 'issued_by']);
        $trn_transport = $trn_transport->map(function ($item) use ($names) {
            
            $status = "Pending";

            if (isset($item->canceled_at)) {
                $status = "Canceled";
            }
            else if (isset($item->issued_at)) {
                $status = "Issued";
            }
            else if (isset($item->confirmed_at)) {
                $status = "Confirmed";
            }
            else if (isset($item->rejected_at)) {
                $status = "Rejected";
            }
            else if (isset($item->booking_at)) {
                $status = "Booked";
            }

            $departure_city = KotaModel::where('kode', $item->departure_city)->first();
            if (!isset($departure_city)) {
                $res["message"] = __('domain.city_not_found_value_29dd4e', ['arg1' => ($item->departure_city)]);
                $this->jsonFalse($res);
            }

            $arrival_city = KotaModel::where('kode', $item->arrival_city)->first();
            if (!isset($arrival_city)) {
                $res["message"] = __('domain.city_not_found_value_29dd4e', ['arg1' => ($item->arrival_city)]);
                $this->jsonFalse($res);
            }

            return [
                "id" => (string) $item->id,
                "nik" => $item->nik,
                "id_dinas" => isset($item->id_dinas) ? (string) $item->id_dinas : null,
                "jenis_transport" => $item->jenis_transport,
                "deskripsi" => $item->deskripsi,
                "departure_date" => $item->departure_date,
                "departure_city" => $departure_city->nama,
                "arrival_city" => $arrival_city->nama,
                "status" => $status,
                "booking_file_path" => $item->booking_file_path,
                "booking_at" => $item->booking_at,
                "booking_by" => $item->booking_by,
                "confirmed_at" => $item->confirmed_at,
                "confirmed_by" => $item->confirmed_by,
                "rejected_at" => $item->rejected_at,
                "rejected_by" => $item->rejected_by,
                "rejected_reason" => $item->rejected_reason,
                "canceled_at" => $item->canceled_at,
                "canceled_by" => $item->canceled_by,
                "canceled_reason" => $item->canceled_reason,
                "tiket_file_path" => $item->file_path,
                ...$this->by_names($item, ['booking_by', 'issued_by'], $names),
                "issued_at" => $item->issued_at,
            ];

        });

        $res["data"] = $trn_transport;
        $this->jsonTrue($res);
    }

    public function get_akomodasi(Request $request)
    {
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $trn_akomodasi = TrnAkomodasiModel::with('hotel')->where('nik', $nik)->get();
        // HR yang booking dan issue voucher
        $names = $this->names_by($trn_akomodasi, ['booking_by', 'issued_by']);
        $trn_akomodasi = $trn_akomodasi->map(function ($item) use ($names) {

            $status = "Pending";

            if (isset($item->canceled_at)) {
                $status = "Canceled";
            }
            else if (isset($item->issued_at)) {
                $status = "Issued";
            }
            else if (isset($item->confirmed_at)) {
                $status = "Confirmed";
            }
            else if (isset($item->rejected_at)) {
                $status = "Rejected";
            }
            else if (isset($item->booking_at)) {
                $status = "Booked";
            }

            return [
                "id" => (string) $item->id,
                "nik" => $item->nik,
                "id_dinas" => isset($item->id_dinas) ? (string) $item->id_dinas : null,
                "kode_hotel" => isset($item->hotel->kode) ? (string) $item->hotel->kode : null,
                "nama_hotel" => isset($item->hotel->kode) ? $item->hotel->nama : null,
                "hotel_lainnya" => $item->hotel_lainnya,
                "deskripsi" => $item->deskripsi,
                "status" => $status,
                "start_date" => $item->start_date,
                "end_date" => $item->end_date,
                "booking_file_path" => $item->booking_file_path,
                "booking_at" => $item->booking_at,
                "booking_by" => $item->booking_by,
                "confirmed_at" => $item->confirmed_at,
                "confirmed_by" => $item->confirmed_by,
                "rejected_at" => $item->rejected_at,
                "rejected_by" => $item->rejected_by,
                "rejected_reason" => $item->rejected_reason,
                "canceled_at" => $item->canceled_at,
                "canceled_by" => $item->canceled_by,
                "canceled_reason" => $item->canceled_reason,
                "tiket_file_path" => $item->file_path,
                ...$this->by_names($item, ['booking_by', 'issued_by'], $names),
                "issued_at" => $item->issued_at,
            ];
        });

        $res["data"] = $trn_akomodasi;
        $this->jsonTrue($res);
    }

    public function cancel_dinas(Request $request)
    {
        $input = $request->all();

        $dinas = TrnDinasModel::where('id', $input["id"])->first();
        if (!isset($dinas)) {
            $res["message"] = __('domain.business_trip_not_found_please_contact_hris_for_correction_010abd');
            $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        try {
            DB::beginTransaction();

            $dinas->canceled_at = Carbon::now();
            $dinas->canceled_by = $nik;
            $dinas->canceled_reason = $input["reason"];
            $dinas->updated_at = Carbon::now();
            $dinas->updated_by = $nik;
            $dinas->save();

            if (isset($dinas->approved_at)) {
                $period = CarbonPeriod::create($dinas->start_date, $dinas->end_date);
                $date = collect(iterator_to_array($period))->map(fn(Carbon $date) => $date->format('Y-m-d'))->toArray();

                $trn_activity = TrnActivityModel::with('activity')->where('nik', $nik)->whereIn('date', $date)->whereHas('activity', function ($query) {
                    $query->where('kategori', "dinas");
                })->get();
                foreach ($trn_activity as $trn) {
                    $trn->delete();
                }
            }
            
            $transport = TrnTransportModel::where('id_dinas', $input["id"])->get();
            foreach ($transport as $t) {
                $t->canceled_at = Carbon::now();
                $t->canceled_by = $nik;
                $t->canceled_reason = $input["reason"];
                $t->updated_at = Carbon::now();
                $t->updated_by = $nik;
                $t->save();
            }

            $akomodasi = TrnAkomodasiModel::where('id_dinas', $input["id"])->get();
            foreach ($akomodasi as $a) {
                $a->canceled_at = Carbon::now();
                $a->canceled_by = $nik;
                $a->canceled_reason = $input["reason"];
                $a->updated_at = Carbon::now();
                $a->updated_by = $nik;
                $a->save();
            }

            DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();
            $res["message"] = __('domain.something_wrong_updating_business_trip_0f39a0');
            $this->jsonFalse($res);
        }

        app(TransactionNotificationService::class)->canceled('dinas', $dinas, (string)$nik, $input["reason"] ?? null);

        $res["message"] = __('domain.business_trip_canceled_successfully_bf38d7');
        $this->jsonTrue($res);
    }

    public function cancel_transport(Request $request)
    {
        $input = $request->all();

        $transport = TrnTransportModel::where('id', $input["id"])->first();
        if (!isset($transport)) {
            $res["message"] = __('domain.transport_not_found_please_contact_hris_for_more_information_b1ed27');
            $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $transport->canceled_at = Carbon::now();
        $transport->canceled_by = $nik;
        $transport->canceled_reason = $input["reason"];
        $transport->updated_at = Carbon::now();
        $transport->updated_by = $nik;
        $transport->save();

        $res["message"] = __('domain.successfully_canceled_transport_58ab6c');
        $this->jsonTrue($res);
    }

    public function cancel_akomodasi(Request $request)
    {
        $input = $request->all();

        $akomodasi = TrnAkomodasiModel::where('id', $input["id"])->first();
        if (!isset($akomodasi)) {
            $res["message"] = __('domain.accomodation_not_found_please_contact_hris_for_more_information_9358d1');
            $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $akomodasi->canceled_at = Carbon::now();
        $akomodasi->canceled_by = $nik;
        $akomodasi->canceled_reason = $input["reason"];
        $akomodasi->updated_at = Carbon::now();
        $akomodasi->updated_by = $nik;
        $akomodasi->save();

        $res["message"] = __('domain.successfully_canceled_accomodation_9ea291');
        $this->jsonTrue($res);
    }

    public function update_dinas(Request $request)
    {
        $validated = Validator::make($request->all(), [
            "id" => "required",
            "tujuan_dinas" => "required",
            "start_date" => "required",
            "end_date" => "required",
            "deskripsi" => "required",
        ], [
            "id.required" => __('request_messages.id_is_required_a25734'),
            "tujuan_dinas.required" => __('request_messages.business_trip_purpose_is_required_094e08'),
            "start_date.required" => __('request_messages.start_date_is_required_2fb6cb'),
            "end_date.required" => __('request_messages.end_date_is_required_757461'),
            "deskripsi.required" => __('request_messages.description_is_required_for_update_6bf21a')
        ]);

        if ($validated->fails()) {
            return response()->json([
                "success" => false,
                "message" => __('domain.validation_error_2aa2d0'),
                "errors" => $validated->errors()
            ], 422);
        }

        $input = $request->all();

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $trn_dinas = TrnDinasModel::where('id', $input["id"])->first();
        if (!isset($trn_dinas)) {
            $res["message"] = __('domain.business_trip_not_found_dc56b4');
            $this->jsonFalse($res);
        }

        $trn_dinas->tujuan_dinas = $input["tujuan_dinas"];
        $trn_dinas->start_date = $input["start_date"];
        $trn_dinas->end_date = $input["end_date"];
        $trn_dinas->deskripsi = $input["deskripsi"];
        $trn_dinas->approved_at = null;
        $trn_dinas->approved_by = null;
        $trn_dinas->updated_at = Carbon::now();
        $trn_dinas->updated_by = $nik;
        $trn_dinas->save();

        app(TransactionNotificationService::class)->updated('dinas', $trn_dinas, (string)$nik);

        $res["message"] = __('domain.business_trip_has_been_updated_b0a55e');
        $this->jsonTrue($res);
    }

    public function confirm_transport(Request $request)
    {
        $input = $request->all();

        $trn_transport = TrnTransportModel::where('id', $input["id"])->first();
        if (!isset($trn_transport)) {
            $res["message"] = __('domain.transport_not_found_847270');
            $this->jsonFalse($res);
        }
        if (isset($trn_transport->canceled_at) || isset($trn_transport->issued_at) || !isset($trn_transport->booking_at)
            || isset($trn_transport->confirmed_at) || isset($trn_transport->rejected_at)) {
            $res["message"] = __('domain.this_booking_is_no_longer_waiting_for_your_confirmation_346365');
            $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $trn_transport->confirmed_at = Carbon::now();
        $trn_transport->confirmed_by = $nik;
        $trn_transport->save();

        app(TransactionNotificationService::class)->confirmed('transport', $trn_transport, (string)$nik);

        $res["message"] = __('domain.transport_has_been_confirmed_af3954');
        $this->jsonTrue($res);
    }

    public function reject_transport(Request $request)
    {
        $input = $request->all();

        $trn_transport = TrnTransportModel::where('id', $input["id"])->first();
        if (!isset($trn_transport)) {
            $res["message"] = __('domain.transport_not_found_847270');
            $this->jsonFalse($res);
        }
        if (isset($trn_transport->canceled_at) || isset($trn_transport->issued_at) || !isset($trn_transport->booking_at)
            || isset($trn_transport->confirmed_at) || isset($trn_transport->rejected_at)) {
            $res["message"] = __('domain.this_booking_is_no_longer_waiting_for_your_confirmation_346365');
            $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $trn_transport->rejected_at = Carbon::now();
        $trn_transport->rejected_by = $nik;
        $trn_transport->rejected_reason = $input["reason"];
        $trn_transport->save();

        app(TransactionNotificationService::class)->rejected('transport', $trn_transport, (string)$nik, $input["reason"] ?? null);

        $res["message"] = __('domain.transport_has_been_rejected_bdb666');
        $this->jsonTrue($res);
    }

    public function confirm_akomodasi(Request $request)
    {
        $input = $request->all();

        $trn_transport = TrnAkomodasiModel::where('id', $input["id"])->first();
        if (!isset($trn_transport)) {
            $res["message"] = __('domain.accomodation_not_found_5e306a');
            $this->jsonFalse($res);
        }
        if (isset($trn_transport->canceled_at) || isset($trn_transport->issued_at) || !isset($trn_transport->booking_at)
            || isset($trn_transport->confirmed_at) || isset($trn_transport->rejected_at)) {
            $res["message"] = __('domain.this_booking_is_no_longer_waiting_for_your_confirmation_346365');
            $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $trn_transport->confirmed_at = Carbon::now();
        $trn_transport->confirmed_by = $nik;
        $trn_transport->save();

        app(TransactionNotificationService::class)->confirmed('akomodasi', $trn_transport, (string)$nik);

        $res["message"] = __('domain.accomodation_has_been_confirmed_aa7aad');
        $this->jsonTrue($res);
    }

    public function reject_akomodasi(Request $request)
    {
        $input = $request->all();

        $trn_transport = TrnAkomodasiModel::where('id', $input["id"])->first();
        if (!isset($trn_transport)) {
            $res["message"] = __('domain.accomodation_not_found_5e306a');
            $this->jsonFalse($res);
        }
        if (isset($trn_transport->canceled_at) || isset($trn_transport->issued_at) || !isset($trn_transport->booking_at)
            || isset($trn_transport->confirmed_at) || isset($trn_transport->rejected_at)) {
            $res["message"] = __('domain.this_booking_is_no_longer_waiting_for_your_confirmation_346365');
            $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $trn_transport->rejected_at = Carbon::now();
        $trn_transport->rejected_by = $nik;
        $trn_transport->rejected_reason = $input["reason"];
        $trn_transport->save();

        app(TransactionNotificationService::class)->rejected('akomodasi', $trn_transport, (string)$nik, $input["reason"] ?? null);

        $res["message"] = __('domain.accomodation_has_been_rejected_c2d166');
        $this->jsonTrue($res);
    }

    public function transport_by_dinas(Request $request)
    {
        $input = $request->all();

        $trn_transport = TrnTransportModel::where('id_dinas', $input["id"])->get();
        // HR yang booking dan issue tiket
        $names = $this->names_by($trn_transport, ['booking_by', 'issued_by']);
        $trn_transport = $trn_transport->map(function ($item) use ($names) {
            
            $status = "Pending";

            if (isset($item->canceled_at)) {
                $status = "Canceled";
            }
            else if (isset($item->issued_at)) {
                $status = "Issued";
            }
            else if (isset($item->confirmed_at)) {
                $status = "Confirmed";
            }
            else if (isset($item->rejected_at)) {
                $status = "Rejected";
            }
            else if (isset($item->booking_at)) {
                $status = "Booked";
            }

            $departure_city = KotaModel::where('kode', $item->departure_city)->first();
            if (!isset($departure_city)) {
                $res["message"] = __('domain.city_not_found_value_29dd4e', ['arg1' => ($item->departure_city)]);
                $this->jsonFalse($res);
            }

            $arrival_city = KotaModel::where('kode', $item->arrival_city)->first();
            if (!isset($arrival_city)) {
                $res["message"] = __('domain.city_not_found_value_29dd4e', ['arg1' => ($item->arrival_city)]);
                $this->jsonFalse($res);
            }

            return [
                "id" => (string) $item->id,
                "nik" => $item->nik,
                "id_dinas" => isset($item->id_dinas) ? (string) $item->id_dinas : null,
                "jenis_transport" => $item->jenis_transport,
                "deskripsi" => $item->deskripsi,
                "departure_date" => $item->departure_date,
                "departure_city" => $departure_city->nama,
                "arrival_city" => $arrival_city->nama,
                "status" => $status,
                "booking_file_path" => $item->booking_file_path,
                "booking_at" => $item->booking_at,
                "booking_by" => $item->booking_by,
                "confirmed_at" => $item->confirmed_at,
                "confirmed_by" => $item->confirmed_by,
                "rejected_at" => $item->rejected_at,
                "rejected_by" => $item->rejected_by,
                "rejected_reason" => $item->rejected_reason,
                "canceled_at" => $item->canceled_at,
                "canceled_by" => $item->canceled_by,
                "canceled_reason" => $item->canceled_reason,
                "tiket_file_path" => $item->file_path,
                ...$this->by_names($item, ['booking_by', 'issued_by'], $names),
                "issued_at" => $item->issued_at,
            ];

        });

        $res["data"] = $trn_transport;
        $this->jsonTrue($res);
    }

    public function akomodasi_by_dinas (Request $request)
    {
        $input = $request->all();

        $trn_akomodasi = TrnAkomodasiModel::with('hotel')->where('id_dinas', $input["id"])->get();
        // HR yang booking dan issue voucher
        $names = $this->names_by($trn_akomodasi, ['booking_by', 'issued_by']);
        $trn_akomodasi = $trn_akomodasi->map(function ($item) use ($names) {

            $status = "Pending";

            if (isset($item->canceled_at)) {
                $status = "Canceled";
            }
            else if (isset($item->issued_at)) {
                $status = "Issued";
            }
            else if (isset($item->confirmed_at)) {
                $status = "Confirmed";
            }
            else if (isset($item->rejected_at)) {
                $status = "Rejected";
            }
            else if (isset($item->booking_at)) {
                $status = "Booked";
            }

            return [
                "id" => (string) $item->id,
                "nik" => $item->nik,
                "id_dinas" => isset($item->id_dinas) ? (string) $item->id_dinas : null,
                "kode_hotel" => isset($item->hotel->kode) ? (string) $item->hotel->kode : null,
                "nama_hotel" => isset($item->hotel->kode) ? $item->hotel->nama : null,
                "hotel_lainnya" => $item->hotel_lainnya,
                "deskripsi" => $item->deskripsi,
                "status" => $status,
                "start_date" => $item->start_date,
                "end_date" => $item->end_date,
                "booking_file_path" => $item->booking_file_path,
                "booking_at" => $item->booking_at,
                "booking_by" => $item->booking_by,
                "confirmed_at" => $item->confirmed_at,
                "confirmed_by" => $item->confirmed_by,
                "rejected_at" => $item->rejected_at,
                "rejected_by" => $item->rejected_by,
                "rejected_reason" => $item->rejected_reason,
                "canceled_at" => $item->canceled_at,
                "canceled_by" => $item->canceled_by,
                "canceled_reason" => $item->canceled_reason,
                "tiket_file_path" => $item->file_path,
                ...$this->by_names($item, ['booking_by', 'issued_by'], $names),
                "issued_at" => $item->issued_at,
            ];
        });

        $res["data"] = $trn_akomodasi;
        $this->jsonTrue($res);
    }
}
