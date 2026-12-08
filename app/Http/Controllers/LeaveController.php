<?php

namespace App\Http\Controllers;

use App\Models\ActivityModel;
use App\Models\AgamaModel;
use App\Models\BiodataModel;
use App\Models\TrnActivityModel;
use App\Models\TrnCutiDetailModel;
use App\Models\TrnCutiImageModel;
use App\Models\TrnCutiModel;
use App\Models\TrnDinasModel;
use App\Models\TrnHariLiburModel;
use App\Models\TrnIzinDetailModel;
use App\Models\TrnIzinImageModel;
use App\Models\TrnIzinModel;
use App\Models\User;
use App\Services\ApprovalEmailService;
use App\Services\GoldenTicketService;
use App\Services\LeaveApprovalService;
use App\Services\LeaveSaldoService;
use App\Services\MassLeaveService;
use App\Services\ShiftService;
use App\Services\TransactionNotificationService;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LeaveController extends BaseController
{

    public function create_leave(Request $request)
    {
        $input = $request->all();

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        // Golden ticket: pengajuan langsung disetujui semua tahap (termasuk potong gaji), tanpa atasan dan tanpa penyetuju potong gaji
        $ticket = app(GoldenTicketService::class)->has_ticket((string)$nik, 'leave');

        // Cek Validitas Activity
        $activity = ActivityModel::where('kode', $input["kode_activity"])->first();
        
        if (!isset($activity)) {
            $res["message"] = __('domain.activity_not_found_please_contact_hris_bbdc9a');
            $this->jsonFalse($res);
        }

        // Kalau bukan kategori cuti atau izin g blh disini
        if ($activity->kategori != 'cuti' && $activity->kategori != 'izin') {
            $res["message"] = __('domain.only_leave_allowed_please_check_your_activity_cf6613');
            $this->jsonFalse($res);
        }

        // Activity dengan is_attachment = 1 wajib melampirkan file
        if ($activity->is_attachment == 1 && empty($input["image"])) {
            $res["message"] = __('domain.attachment_is_required_for_value_868157', ['arg1' => (trim($activity->nama))]);
            $this->jsonFalse($res);
        }

        // Untuk cek dualitas data di trn activity (Ini untuk report)
        $trn_activity_check = TrnActivityModel::with('activity')->whereIn('date', $input["date"])->whereHas('activity', function ($query) {
            $query->where('kategori', 'cuti')->orWhere('kategori', '=', 'izin');
        })->where('nik', $nik)->get();

        // Cuti / izin yang masih aktif (pending / approved, tidak ditolak atau dibatalkan) di tanggal yang sama
        $trn_cuti_detail_check = TrnCutiDetailModel::with(['cuti', 'activity'])->whereIn('date', $input["date"])->whereHas('cuti', function ($query) use ($nik) {
            $query->where('nik', $nik)->whereNull("rejected_at")->whereNull("canceled_at");
        })->get();

        $trn_izin_detail_check = TrnIzinDetailModel::with(['izin', 'activity'])->whereIn('date', $input['date'])->whereHas('izin', function ($query) use ($nik) {
            $query->where('nik', $nik)->whereNull("rejected_at")->whereNull("canceled_at");
        })->get();

        // Satu pesan untuk semua yang sudah ada di tanggal itu: activity (hasil approval / input HRIS), cuti, izin
        $conflict = $this->conflict_message(collect()
            ->concat($trn_activity_check->map(fn($a) => ["name" => $a->activity?->nama ?? "Leave", "dates" => [$a->date], "status" => "Approved"]))
            ->concat($trn_cuti_detail_check->map(fn($d) => ["name" => $d->activity?->nama ?? "Leave", "dates" => [$d->date], "status" => LeaveSaldoService::status($d->cuti)]))
            ->concat($trn_izin_detail_check->map(fn($d) => ["name" => $d->activity?->nama ?? "Permission", "dates" => [$d->date], "status" => isset($d->izin->approved_at) ? "Approved" : "Pending"])));

        if (isset($conflict)) {
            $res["message"] = $conflict;
            $this->jsonFalse($res);
        }

        if ($activity->kategori == 'cuti') {

            // Cuti akan dibagi 2, yang kurangi plafon dan yang tidak kurangi plafon
            if ($activity->is_plafon_cuti == 1) {

                $saldo_service = app(LeaveSaldoService::class);

                if ($saldo_service->periods((string)$nik)->isEmpty()) {
                    $res["message"] = __('domain.leave_limit_has_not_inserted_please_contact_hris_immediately_55223f');
                    $this->jsonFalse($res);
                }

                // Penagambilan shift dan hari libur untuk validasi cuti
                $biodata = BiodataModel::where('nik', $nik)->first();
                $shifts = new ShiftService(); // shift yang berlaku per tanggal

                if (!$shifts->has_shift((string)$nik)) {
                    $res["message"] = __('domain.shift_not_found_please_contact_hris_0a3b7a');
                    $this->jsonFalse($res);
                }

                // Cuti bersama yang tidak memotong cuti sudah meliburkan karyawan: seluruh pengajuan ditolak bila menyentuh tanggalnya
                $this->rejectMassLeaveDates((string)$nik, $input["date"]);

                $years = array_unique(array_map(function ($d) {
                    return Carbon::parse($d)->year;
                }, $input["date"]));

                $hari_libur = TrnHariLiburModel::whereIn(DB::raw('YEAR(date)'), $years)->get()->map(function ($item) {
                    return [
                        "tanggal" => $item->date,
                        "keterangan" => $item->deskripsi
                    ];
                });

                try {
                    DB::beginTransaction();

                    $trn_cuti = new TrnCutiModel();
                    $trn_cuti->nik = $nik;
                    $trn_cuti->reason = $input["reason"];
                    $trn_cuti->created_at = Carbon::now();
                    $trn_cuti->updated_at = Carbon::now();
                    $trn_cuti->created_by = $nik;
                    $trn_cuti->updated_by = $nik;
                    $trn_cuti->save();

                    // Cek tanggal cuti apakah bisa diambil
                    foreach ($input["date"] as $date) {

                        // Cek shift kalau hari libur kasih error
                        $shift_day = $shifts->day((string)$nik, $date);

                        if (!isset($shift_day)) {
                            $res["message"] = __('domain.shift_not_found_please_contact_hris_0a3b7a');
                            $this->jsonFalse($res);
                        }

                        if (!isset($shift_day->waktu_masuk) && !isset($shift_day->waktu_keluar)) {
                            $res["message"] = __('domain.value_is_not_your_working_time_please_change_the_date_4cd7d3', ['arg1' => ($date)]);
                            $this->jsonFalse($res);
                        }

                        // Cek hari libur
                        $hari_liburr = $hari_libur->where('tanggal', $date)->first();
                        if (isset($hari_liburr)) {
                            $res["message"] = __('domain.holiday_date_has_been_chosen_please_change_to_another_date_c5747e');
                            $this->jsonFalse($res);
                        }
                    }

                    // Bagi per tanggal: plafon yang paling dulu hangus -> pinjam cuti (batas per perusahaan) -> potong gaji
                    $allocation = $saldo_service->allocate((string)$nik, $input["date"], $input["kode_activity"]);

                    if (!isset($allocation)) {
                        $res["message"] = __('domain.leave_limit_has_not_inserted_please_contact_hris_immediately_55223f');
                        $this->jsonFalse($res);
                    }

                    // Potong gaji hanya boleh kalau penyetuju finalnya sudah di-setting untuk perusahaan / lokasi karyawan
                    if (!$ticket && collect($allocation)->contains(fn($day) => $day["tipe"] == "potong_gaji") && $saldo_service->potongGajiApprover((string)$nik) === null) {
                        $this->potongGajiNotSet();
                    }

                    foreach ($allocation as $day) {
                        if (!isset($day["kode_activity"])) {
                            $res["message"] = __('domain.unpaid_leave_activity_not_found_please_contact_hris_e3f424');
                            $this->jsonFalse($res);
                        }

                        $trn_cuti_detail = new TrnCutiDetailModel();
                        $trn_cuti_detail->id_plafon = $day["id_plafon"];
                        $trn_cuti_detail->id_header = $trn_cuti->id;
                        $trn_cuti_detail->kode_activity = $day["kode_activity"];
                        $trn_cuti_detail->tipe = $day["tipe"];
                        $trn_cuti_detail->date = $day["date"];
                        $trn_cuti_detail->created_at = Carbon::now();
                        $trn_cuti_detail->updated_at = Carbon::now();
                        $trn_cuti_detail->created_by = $nik;
                        $trn_cuti_detail->updated_by = $nik;
                        $trn_cuti_detail->save();
                    }

                    if (isset($input["image"])) {

                        foreach($input["image"] as $image) {

                            if (is_object($image)) {
                                $image = (array) $image;
                            }

                            $nama = $nik.'_'.Carbon::now()->format('Y_m_d_H_i_s_v');
                            $image_path = $this->validate_upload_path($image, $nama, 'cuti');

                            $trn_cuti_image = new TrnCutiImageModel();
                            $trn_cuti_image->id_trn_cuti = $trn_cuti->id;
                            $trn_cuti_image->image_path = $image_path;
                            $trn_cuti_image->save();
                        }
                    }

                    if ($ticket) {
                        $this->auto_approve_cuti($trn_cuti, (string)$nik);
                    }

                    DB::commit();

                } catch (Exception $e) {
                    DB::rollBack();
                    $res["message"] = __('domain.saving_leave_failed_71f2da');
                    $this->jsonFalse($res);
                }
            }
            else {

                // Cek Hari Total hari yang diambil melewati batas cuti
                if ($activity->max_day != 0 && count($input["date"]) > $activity->max_day) {
                    $res["message"] = __('domain.total_days_allowed_equal_to_value_please_reduce_the_amount_of_date_entered_e06e83', ['arg1' => ($activity->max_day)]);
                    $this->jsonFalse($res);
                }

                $biodata = BiodataModel::where('nik', $nik)->first();
                $shifts = new ShiftService(); // shift yang berlaku per tanggal

                if (!$shifts->has_shift((string)$nik)) {
                    $res["message"] = __('domain.shift_not_found_please_contact_hris_0a3b7a');
                    $this->jsonFalse($res);
                }

                $years = array_unique(array_map(function ($d) {
                    return Carbon::parse($d)->year;
                }, $input["date"]));

                $hari_libur = TrnHariLiburModel::whereIn(DB::raw('YEAR(date)'), $years)->get()->map(function ($item) {
                    return [
                        "tanggal" => $item->date,
                        "keterangan" => $item->deskripsi
                    ];
                });

                // Cuti yang boleh diambil hanya untuk married
                if ($activity->is_married == 1 && $biodata->kode_status_pernikahan != "SP001") {
                    $res["message"] = __('domain.leave_only_for_married_individual_311b7e');
                    $this->jsonFalse($res);
                }

                // Cuti yang boleh diambil hanya untuk gender
                if (!in_array($biodata->jenis_kelamin, explode("/", $activity->jekel))) {
                    $res["message"] = __('domain.leave_only_permitted_for_gender_value_766503', ['arg1' => ($activity->jekel)]);
                    $this->jsonFalse($res);
                }

                if (!$ticket && $activity->is_cuti_tidak_dibayar == 1 && app(LeaveSaldoService::class)->potongGajiApprover((string)$nik) === null) {
                    $this->potongGajiNotSet();
                }

                try {
                    DB::beginTransaction();

                    $trn_cuti = new TrnCutiModel();
                    $trn_cuti->nik = $nik;
                    $trn_cuti->reason = $input["reason"];
                    $trn_cuti->created_at = Carbon::now();
                    $trn_cuti->updated_at = Carbon::now();
                    $trn_cuti->created_by = $nik;
                    $trn_cuti->updated_by = $nik;
                    $trn_cuti->save();

                    foreach ($input["date"] as $date) {
                        // Cek shift kalau hari libur kasih error
                        $shift_day = $shifts->day((string)$nik, $date);

                        if (!isset($shift_day)) {
                            $res["message"] = __('domain.shift_not_found_please_contact_hris_0a3b7a');
                            $this->jsonFalse($res);
                        }

                        if (!isset($shift_day->waktu_masuk) && !isset($shift_day->waktu_keluar)) {
                            $res["message"] = __('domain.value_is_not_your_working_time_please_change_the_date_4cd7d3', ['arg1' => ($date)]);
                            $this->jsonFalse($res);
                        }

                        // Cek hari libur
                        $hari_liburr = $hari_libur->where('tanggal', $date)->first();
                        if (isset($hari_liburr)) {
                            $res["message"] = __('domain.holiday_date_has_been_chosen_please_change_to_another_date_c5747e');
                            $this->jsonFalse($res);
                        }

                        $trn_cuti_detail = new TrnCutiDetailModel();
                        $trn_cuti_detail->id_plafon = null;
                        $trn_cuti_detail->id_header = $trn_cuti->id;
                        $trn_cuti_detail->kode_activity = $input["kode_activity"];
                        $trn_cuti_detail->tipe = app(LeaveSaldoService::class)->tipeFor($activity);
                        $trn_cuti_detail->date = $date;
                        $trn_cuti_detail->created_at = Carbon::now();
                        $trn_cuti_detail->updated_at = Carbon::now();
                        $trn_cuti_detail->created_by = $nik;
                        $trn_cuti_detail->updated_by = $nik;
                        $trn_cuti_detail->save();
                    }

                    if (isset($input["image"])) {

                        foreach($input["image"] as $image) {
                            if (is_object($image)) {
                                $image = (array) $image;
                            }

                            $nama = $nik.'_'.Carbon::now()->format('Y_m_d_H_i_s_v');
                            $image_path = $this->validate_upload_path($image, $nama, 'cuti');

                            $trn_cuti_image = new TrnCutiImageModel();
                            $trn_cuti_image->id_trn_cuti = $trn_cuti->id;
                            $trn_cuti_image->image_path = $image_path;
                            $trn_cuti_image->save();
                        }
                    }

                    if ($ticket) {
                        $this->auto_approve_cuti($trn_cuti, (string)$nik);
                    }

                    DB::commit();
                } catch (Exception $e) {
                    DB::rollBack();
                    $res["message"] = __('domain.saving_leave_failed_71f2da');
                    $this->jsonFalse($res);
                }
                
            }
        }
        else {
            $years = array_unique(array_map(function ($d) {
                return Carbon::parse($d)->year;
            }, $input["date"]));

            $biodata = BiodataModel::where('nik', $nik)->first();
            $shifts = new ShiftService(); // shift yang berlaku per tanggal

            if (!$shifts->has_shift((string)$nik)) {
                $res["message"] = __('domain.shift_not_found_please_contact_hris_0a3b7a');
                $this->jsonFalse($res);
            }

            $hari_libur = TrnHariLiburModel::whereIn(DB::raw('YEAR(date)'), $years)->get()->map(function ($item) {
                return [
                    "tanggal" => $item->date,
                    "keterangan" => $item->deskripsi
                ];
            });

            // Izin yang boleh diambil hanya untuk married
            if ($activity->is_married == 1 && $biodata->kode_status_pernikahan != "SP001") {
                $res["message"] = __('domain.leave_only_for_married_individual_311b7e');
                $this->jsonFalse($res);
            }

            // Izin yang boleh diambil hanya untuk gender
            if (!in_array($biodata->jenis_kelamin, explode("/", $activity->jekel))) {
                $res["message"] = __('domain.leave_only_permitted_for_gender_value_766503', ['arg1' => ($activity->jekel)]);
                $this->jsonFalse($res);
            }

            try {
                DB::beginTransaction();
                $trn_izin = new TrnIzinModel();
                $trn_izin->nik = $nik;
                $trn_izin->reason = $input["reason"];
                $trn_izin->created_at = Carbon::now();
                $trn_izin->updated_at = Carbon::now();
                $trn_izin->created_by = $nik;
                $trn_izin->updated_by = $nik;
                $trn_izin->save();

                foreach ($input["date"] as $date) {
                    // Cek shift kalau hari libur kasih error
                    $shift_day = $shifts->day((string)$nik, $date);

                    if (!isset($shift_day)) {
                        $res["message"] = __('domain.shift_not_found_please_contact_hris_0a3b7a');
                        $this->jsonFalse($res);
                    }

                    if (!isset($shift_day->waktu_masuk) && !isset($shift_day->waktu_keluar)) {
                        $res["message"] = __('domain.value_is_not_your_working_time_please_change_the_date_4cd7d3', ['arg1' => ($date)]);
                        $this->jsonFalse($res);
                    }

                    // Cek hari libur
                    $hari_liburr = $hari_libur->where('tanggal', $date)->first();
                    if (isset($hari_liburr)) {
                        $res["message"] = __('domain.holiday_date_has_been_chosen_please_change_to_another_date_c5747e');
                        $this->jsonFalse($res);
                    }

                    $trn_izin_detail = new TrnIzinDetailModel();
                    $trn_izin_detail->id_header = $trn_izin->id;
                    $trn_izin_detail->kode_activity = $input["kode_activity"];
                    $trn_izin_detail->date = $date;
                    $trn_izin_detail->start_time = isset($input["start_time"]) ? $input["start_time"] : null;
                    $trn_izin_detail->end_time = isset($input["end_time"]) ? $input["end_time"] : null;
                    $trn_izin_detail->created_at = Carbon::now();
                    $trn_izin_detail->updated_at = Carbon::now();
                    $trn_izin_detail->created_by = $nik;
                    $trn_izin_detail->updated_by = $nik;
                    $trn_izin_detail->save();
                }

                if (isset($input["image"])) {

                    foreach($input["image"] as $image) {

                        if (is_object($image)) {
                            $image = (array) $image;
                        }

                        $nama = $nik.'_'.Carbon::now()->format('Y_m_d_H_i_s_v');
                        $image_path = $this->validate_upload_path($image, $nama, 'izin');

                        $trn_izin_image = new TrnIzinImageModel();
                        $trn_izin_image->id_trn_izin = $trn_izin->id;
                        $trn_izin_image->image_path = $image_path;
                        $trn_izin_image->save();
                    }
                }

                if ($ticket) {
                    app(LeaveApprovalService::class)->approve_izin($trn_izin, (string)$nik, (string)$input["kode_activity"]);
                }

                DB::commit();
            } catch (Exception $e) {
                DB::rollBack();
                $res["message"] = __('domain.saving_leave_failed_71f2da');
                $this->jsonFalse($res);
            }
        }

        $trn = $activity->kategori == 'cuti' ? $trn_cuti : $trn_izin;
        if ($ticket) {
            // Tidak ada yang perlu approve: tidak ke atasan, pemohon diberi tahu sudah disetujui otomatis
            app(TransactionNotificationService::class)->approvedByTicket($activity->kategori, $trn);
        } else {
            app(TransactionNotificationService::class)->submitted($activity->kategori, $trn, (string)$nik);
            (new ApprovalEmailService())->send_request($activity->kategori, (string)$trn->id);
        }

        $res["message"] = __('domain.leave_has_been_created_e1ef9d');
        $this->jsonTrue($res);
    }

    // Golden ticket: semua tahap cuti disetujui pemohon sendiri saat pengajuan (approved_by = nik pemohon), termasuk tahap final potong gaji
    private function auto_approve_cuti(TrnCutiModel $trn, string $nik): void
    {
        app(LeaveApprovalService::class)->approve_cuti($trn->load('cuti_detail'), $nik, true);
    }

    /**
     * Cuti tahunan tidak boleh di tanggal cuti bersama yang tidak memotong cuti (karyawan sudah libur, kecuali yang di-exception).
     * Seluruh pengajuan ditolak dan pesannya menyebut tanggal dan nama cuti bersamanya; code dipakai mobile bila perlu.
     *
     * @param array<int, mixed> $dates
     */
    private function rejectMassLeaveDates(string $nik, array $dates): void
    {
        $dates = array_values(array_filter(array_map(fn($d) => is_string($d) ? substr($d, 0, 10) : null, $dates)));
        if (!$dates) {
            return;
        }

        $mass = app(MassLeaveService::class)->forNik($nik, min($dates), max($dates));
        $hit = array_intersect_key($mass, array_flip($dates));
        if (!$hit) {
            return;
        }

        $this->jsonFalse([
            "message" => __('domain.mass_leave_date_chosen', [
                'arg1' => implode(', ', array_keys($hit)),
                'arg2' => implode(', ', array_unique(array_values($hit))),
            ]),
            "code" => "mass_leave_date",
        ]);
    }

    // Penyetuju cuti potong gaji belum di-setting untuk perusahaan / lokasi karyawan; code dipakai mobile untuk pesan "hubungi HR"
    private function potongGajiNotSet()
    {
        $this->jsonFalse([
            "message" => __('domain.unpaid_leave_approval_has_not_been_set_for_your_company_and_location_please__d1a1b5'),
            "code" => "unpaid_leave_approval_not_set"
        ]);
    }

    public function get_leave_type(Request $request)
    {

        $token = $request->bearerToken();
        $nik = $this->getNik($token);
        $biodata = BiodataModel::with('status_nikah')->where('nik', $nik)->first();

        // max_day = sisa plafon yang bisa dipakai, max_cuti_pinjam = sisa batas pinjam (sama dengan pembagian saat pengajuan)
        $saldo = app(LeaveSaldoService::class)->summary((string)$nik);
        // false = penyetuju cuti potong gaji belum di-setting, mobile menampilkan "hubungi HR" sebelum mengirim
        $can_unpaid_leave = app(LeaveSaldoService::class)->potongGajiApprover((string)$nik) !== null;

        $cuti = ActivityModel::where('kategori', 'cuti')->orWhere('kategori', 'izin')->get()->map(function ($item) use ($saldo, $can_unpaid_leave, $biodata) {
            if ($item->is_plafon_cuti == 1) {
                $item->max_day = (string) max($saldo["available"], 0);
            }

            $gender = explode('/', $item->jekel);
            
            if (!in_array($biodata->jenis_kelamin, $gender)) {
                return null;
            }

            if (isset($item->kode_agama)) {
                $agama = explode(';', $item->kode_agama);
                if (!in_array($biodata->kode_agama, $agama)) {
                    return null;
                }
            }

            if ($item->is_married == 1 && $biodata->status_nikah?->nama != "Nikah") {
                return null;
            }

            $item->id = (string) $item->kode;
            $item->max_cuti_pinjam = $item->is_plafon_cuti == 1 ? $saldo["borrow_left"] : 0;
            $item->can_unpaid_leave = $can_unpaid_leave;
            return $item;
        });

        $cuti = $cuti->filter(function ($item) {
            return !is_null($item);
        })->values();

        $res["data"] = $cuti;
        $this->jsonTrue($res);
    }

    public function get_trn_leave()
    {
        $nik = $this->getNik(request()->bearerToken());

        // Siapa yang approve (atasan, penyetuju final potong gaji) dan reject
        $cuti_by = ['approved_by', 'approved_final_by', 'rejected_by', 'cancel_approved_by', 'cancel_rejected_by'];
        $trn_leave = TrnCutiModel::with([
            'cuti_detail.activity',
            'cuti_image'
        ])->where('nik', $nik)->get();
        $cuti_names = $this->names_by($trn_leave, $cuti_by);

        $trn_leave = $trn_leave->map(function ($item) use ($cuti_by, $cuti_names) {

            $date = $item->cuti_detail->pluck('date');
            // Permintaan pembatalan menunggu atasan: cuti masih berlaku sampai disetujui
            $status = LeaveSaldoService::cancelPending($item) ? "Cancel Requested" : $this->realized_status(LeaveSaldoService::status($item), $date);
            $activity_name = array_unique($item->cuti_detail->pluck('activity.nama')->toArray());
            $act_name = null;
            $kode_act = null;

            foreach ($activity_name as $name) {
                if (!isset($act_name)) {
                    $act_name = $name;
                }
                else {
                    $act_name = $act_name.", ".$name;
                }
            }
            
            $kode_activity = $item->cuti_detail->pluck('activity.kode')->toArray();

            foreach ($kode_activity as $kode) {
                $kode_act = $kode;
            }

            return [
                "id" => (string) $item->id,
                "reason" => $item->reason,
                "start_date" => Carbon::parse($date->min(fn($d) => Carbon::parse($d)))->format('Y-m-d'),
                "end_date" => Carbon::parse($date->max(fn($d) => Carbon::parse($d)))->format('Y-m-d'),
                "date" => $date,
                "start_time" => null,
                "end_time" => null,
                "type" => "cuti",
                "activity_id" => (string) $kode_act,
                "activity_name" => $act_name,
                "status" => $status,
                // Hari pinjam cuti (hutang, dipotong dari plafon tahun berikutnya) dan hari potong gaji di pengajuan ini
                "borrowed_days" => $item->cuti_detail->where('tipe', 'pinjam')->count(),
                "unpaid_days" => $item->cuti_detail->where('tipe', 'potong_gaji')->count(),
                "image" => count($item->cuti_image) <= 0 ? null : $item->cuti_image->pluck('image_path'),
                "rejected_reason" => $item->rejected_reason,
                "canceled_reason" => $item->canceled_reason,
                // Permintaan pembatalan (sudah di-approve): alasan karyawan, dan alasan atasan bila ditolak
                "cancel_requested_at" => $item->cancel_requested_at,
                "cancel_request_reason" => $item->cancel_request_reason,
                "cancel_rejected_reason" => $item->cancel_rejected_reason,
                ...$this->by_names($item, $cuti_by, $cuti_names),
                "created_at" => $item->created_at,
                "updated_at" => $item->updated_at
            ];

        });

        $izin_by = ['approved_by', 'rejected_by', 'cancel_approved_by', 'cancel_rejected_by'];
        $trn_izin = TrnIzinModel::with([
            'izin_detail.activity',
            'izin_image'
        ])->where('nik', $nik)->get();
        $izin_names = $this->names_by($trn_izin, $izin_by);

        $trn_izin = $trn_izin->map(function ($item) use ($izin_by, $izin_names) {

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

            $date = $item->izin_detail->pluck('date');
            $status = LeaveSaldoService::cancelPending($item) ? "Cancel Requested" : $this->realized_status($status, $date);
            $start_time = $item->izin_detail->pluck('start_time');
            $end_time = $item->izin_detail->pluck('end_time');
            $activity_name = array_unique($item->izin_detail->pluck('activity.nama')->toArray());
            $act_name = null;
            $kode_act = null;

            $format_start = optional(
                $start_time->filter()->min(fn ($d) => Carbon::parse($d))
            )->format('H:i:s');

            $format_end = optional(
                $end_time->filter()->min(fn ($d) => Carbon::parse($d))
            )->format('H:i:s');

            foreach ($activity_name as $name) {
                if (!isset($act_name)) {
                    $act_name = $name;
                }
                else {
                    $act_name = $act_name.", ".$name;
                }
            }

            $kode_activity = $item->izin_detail->pluck('activity.kode')->toArray();

            foreach ($kode_activity as $kode) {
                $kode_act = $kode;
            }

            return [
                "id" => (string) $item->id,
                "reason" => $item->reason,
                "start_date" => Carbon::parse($date->min(fn($d) => Carbon::parse($d)))->format('Y-m-d'),
                "end_date" => Carbon::parse($date->max(fn($d) => Carbon::parse($d)))->format('Y-m-d'),
                "date" => $date,
                "start_time" => $format_start,
                "end_time" => $format_end,
                "type" => "izin",
                "kode_activity" => (string) $kode_act,
                "activity_name" => $act_name,
                "status" => $status,
                "image" => count($item->izin_image) <= 0 ? null : $item->izin_image->pluck('image_path'),
                "rejected_reason" => $item->rejected_reason,
                "canceled_reason" => $item->canceled_reason,
                // Permintaan pembatalan (sudah di-approve): alasan karyawan, dan alasan atasan bila ditolak
                "cancel_requested_at" => $item->cancel_requested_at,
                "cancel_request_reason" => $item->cancel_request_reason,
                "cancel_rejected_reason" => $item->cancel_rejected_reason,
                ...$this->by_names($item, $izin_by, $izin_names),
                "created_at" => $item->created_at,
                "updated_at" => $item->updated_at
            ];

        });

        $data = array_merge($trn_leave->toArray(), $trn_izin->toArray());

        // Pengajuan terbaru di atas
        usort($data, function ($a, $b) {
            return [strtotime((string) $b["created_at"]) ?: 0, (int) $b["id"]] <=> [strtotime((string) $a["created_at"]) ?: 0, (int) $a["id"]];
        });

        $res["data"] = $data;
        $this->jsonTrue($res);
    }

    // Approved dan tanggal pertamanya sudah lewat / hari ini (sedang atau sudah dipakai) = Realized
    private function realized_status(string $status, $dates): string
    {
        if ($status == "Approved" && $dates->isNotEmpty() && Carbon::parse($dates->min())->lte(Carbon::today())) {
            return "Realized";
        }

        return $status;
    }

    /**
     * Pembatalan cuti / izin oleh pemiliknya:
     * - belum di-approve atasan: langsung batal, saldo kembali (saldo dihitung dari pengajuan yang tidak dibatalkan)
     * - sudah di-approve dan belum dimulai: jadi permintaan pembatalan (cancel_requested_*), atasan yang memutuskan
     *   lewat trn_approved / trn_rejected; cuti tetap berlaku sampai disetujui
     * - sudah dimulai / lewat (Realized), atau cuti potong gaji yang sudah approval final (gaji mungkin sudah dipotong):
     *   tidak bisa dibatalkan
     */
    public function cancel_leave(Request $request)
    {
        $input = $request->all();
        $nik = (string) $this->getNik(request()->bearerToken());

        $activity = isset($input["kode_activity"]) ? ActivityModel::where('kode', $input["kode_activity"])->first() : null;
        if (!isset($activity) || !in_array($activity->kategori, ["cuti", "izin"])) {
            $res["message"] = __('domain.activity_is_not_categorized_as_leave_89e082');
            $this->jsonFalse($res);
        }

        // id cuti dan izin bisa sama angkanya, jadi tabel diambil dari "type" (dikirim get_trn_leave); mobile lama yang
        // belum mengirimnya memakai kategori kode_activity
        $type = in_array($input["type"] ?? null, ["cuti", "izin"]) ? $input["type"] : $activity->kategori;
        $is_cuti = $type == "cuti";

        // Hanya pengajuan milik karyawan yang login
        $trn_leave = !isset($input["id"]) ? null : ($is_cuti
            ? TrnCutiModel::with('cuti_detail')->where('id', $input["id"])->where('nik', $nik)->first()
            : TrnIzinModel::with('izin_detail')->where('id', $input["id"])->where('nik', $nik)->first());

        // kode_activity harus milik pengajuan itu, supaya pengajuan lain dengan id yang sama tidak ikut terbatalkan
        if (isset($trn_leave) && !($is_cuti ? $trn_leave->cuti_detail : $trn_leave->izin_detail)->contains('kode_activity', $activity->kode)) {
            $trn_leave = null;
        }

        if (!isset($trn_leave)) {
            $res["message"] = __('domain.leave_not_found_49cc68');
            $this->jsonFalse($res);
        }

        if (isset($trn_leave->canceled_at) || isset($trn_leave->rejected_at)) {
            $res["message"] = __('domain.leave_has_already_been_canceled_or_rejected_c37d3b');
            $this->jsonFalse($res);
        }

        if (LeaveSaldoService::cancelPending($trn_leave)) {
            $res["message"] = __('domain.cancellation_has_already_been_requested_waiting_for_your_leader_s_approval_231c65');
            $this->jsonFalse($res);
        }

        $dates = ($is_cuti ? $trn_leave->cuti_detail : $trn_leave->izin_detail)->pluck('date');
        $started = $dates->isNotEmpty() && Carbon::parse($dates->min())->lte(Carbon::today());
        $approved = isset($trn_leave->approved_at);

        if ($approved && $started) {
            $res["message"] = __('domain.realized_leave_cannot_be_canceled_62a64d');
            $this->jsonFalse($res);
        }

        if ($is_cuti && isset($trn_leave->approved_final_at) && app(LeaveSaldoService::class)->needsFinalApproval($trn_leave)) {
            $res["message"] = __('domain.unpaid_leave_that_has_been_fully_approved_cannot_be_canceled_the_salary_dedu_c3a4a1');
            $this->jsonFalse($res);
        }

        $reason = $input["reason"] ?? null;

        // Sudah di-approve: atasan harus menyetujui pembatalannya
        if ($approved) {
            $trn_leave->cancel_requested_at = Carbon::now();
            $trn_leave->cancel_requested_by = $nik;
            $trn_leave->cancel_request_reason = $reason;
            $trn_leave->cancel_rejected_at = null;
            $trn_leave->cancel_rejected_by = null;
            $trn_leave->cancel_rejected_reason = null;
            $trn_leave->updated_at = Carbon::now();
            $trn_leave->updated_by = $nik;
            $trn_leave->save();

            app(TransactionNotificationService::class)->cancelRequested($type, $trn_leave, $nik, $reason);
            (new ApprovalEmailService())->send_cancel_request($type, (string)$trn_leave->id);

            $res["message"] = __('domain.cancellation_requested_waiting_for_your_leader_s_approval_842f2a');
            $this->jsonTrue($res);
        }

        // Belum di-approve: langsung batal
        $trn_leave->canceled_at = Carbon::now();
        $trn_leave->canceled_by = $nik;
        $trn_leave->canceled_reason = $reason;
        $trn_leave->updated_at = Carbon::now();
        $trn_leave->updated_by = $nik;
        $trn_leave->save();

        // plafon yang kembali kosong dipakai dulu untuk hari pinjam pengajuan lain
        if ($is_cuti) {
            app(LeaveSaldoService::class)->rebalance($nik);
        }

        app(TransactionNotificationService::class)->canceled($type, $trn_leave, $nik, $reason);

        $res["message"] = __('domain.successfully_canceled_leave_fcf8f6');
        $this->jsonTrue($res);
    }

    // public function get_trn_leave_approval()
    // {
    //     $user_id = resolve('user_id');
    //     $user = User::with('pengguna')->where('id', $user_id)->first();
    //     $nik = $user->pengguna->nik;

        
    // }

    // public function approve_leave($id, $id_activity)
    // {
    //     $activity = ActivityModel::where('id', $id_activity)->first();

    //     if ($activity->kategori = "cuti") {
    //         $trn_leave = TrnCutiModel::with('cuti_detail')->where('id', $id)->first();
    //     }
    //     else if ($activity->kategori = "izin") {
    //         $trn_leave = TrnIzinModel::with('izin_detail')->where('id', $id)->first();
    //     }
    //     else {
    //         $res["message"] = "Activity is not categorized as leave";
    //         $this->jsonFalse($res);
    //     }

    //     if (!isset($trn_leave)) {
    //         $res["message"] = "Leave not found";
    //         $this->jsonFalse($res);
    //     }

    //     $user_id = resolve('user_id');
    //     $user = User::with('pengguna')->where('id', $user_id)->first();
    //     $nik = $user->pengguna->nik;

    //     $trn_leave->approved_at = Carbon::now();
    //     $trn_leave->approved_by = $nik;
    //     $trn_leave->updated_at = Carbon::now();
    //     $trn_leave->updated_by = $nik;
    //     $trn_leave->save();

        

    //     foreach (isset($trn_leave->cuti_detail) ? $trn_leave->cuti_detail : $trn_leave->izin_detail as $leave) {

    //         ## Cek apakah exists
    //         $trn_activity = TrnActivityModel::with('activity')->where('nik', $trn_leave->nik)->where('date', $leave->date)->first();
    //         ## Kalau exists kalau dinas dan submit cuti maka overwrite
    //         if (isset($trn_activity) && $trn_activity->activity->kategori == "dinas" && $activity->kategori == "cuti") {
    //             $trn_activity->id_activity = $id_activity;
    //             $trn_activity->updated_at = Carbon::now();
    //             $trn_activity->updated_by = $nik;
    //             $trn_activity->save();
    //         }
    //         ## Kalau tidak exists insert
    //         if (!isset($trn_activity)) {
    //             $trn_activity = new TrnActivityModel();
    //             $trn_activity->nik = $trn_leave->nik;
    //             $trn_activity->id_activity = $id_activity;
    //             $trn_activity->date = $leave->date;
    //             $trn_activity->created_at = Carbon::now();
    //             $trn_activity->updated_at = Carbon::now();
    //             $trn_activity->created_by = $trn_leave->nik;
    //             $trn_activity->updated_by = $nik;
    //             $trn_activity->save();
    //         }
    //     }

    //     $res["message"] = "Successfully approved leave";
    //     $this->jsonTrue($res);
    // }

    // public function reject_leave(Request $request, $id, $id_activity)
    // {
    //     $input = $request->all();
    //     $activity = ActivityModel::where('id', $id_activity)->first();

    //     if ($activity->kategori = "cuti") {
    //         $trn_leave = TrnCutiModel::where('id', $id)->first();
    //     }
    //     else if ($activity->kategori = "izin") {
    //         $trn_leave = TrnIzinModel::where('id', $id)->first();
    //     }
    //     else {
    //         $res["message"] = "Activity is not categorized as leave";
    //         $this->jsonFalse($res);
    //     }

    //     if (!isset($trn_leave)) {
    //         $res["message"] = "Leave not found";
    //         $this->jsonFalse($res);
    //     }

    //     $user_id = resolve('user_id');
    //     $user = User::with('pengguna')->where('id', $user_id)->first();
    //     $nik = $user->pengguna->nik;

    //     $trn_leave->rejected_at = Carbon::now();
    //     $trn_leave->rejected_by = $nik;
    //     $trn_leave->rejected_reason = $input["rejected_reason"];
    //     $trn_leave->updated_at = Carbon::now();
    //     $trn_leave->updated_by = $nik;
    //     $trn_leave->save();

    //     $res["message"] = "Successfully reject leave";
    //     $this->jsonTrue($res);
    // }
}
