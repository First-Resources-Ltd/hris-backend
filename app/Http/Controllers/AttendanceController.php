<?php

namespace App\Http\Controllers;

use App\Models\ActivityModel;
use App\Models\BiodataModel;
use App\Models\TrnActivityModel;
use App\Models\TrnAttendanceModel;
use App\Models\TrnCutiDetailModel;
use App\Models\TrnDinasModel;
use App\Models\TrnDinasNewModel;
use App\Models\TrnIzinDetailModel;
use App\Services\ApprovalEmailService;
use App\Services\AttendanceCorrectionService;
use App\Services\ShiftService;
use App\Models\User;
use App\Services\LeaveSaldoService;
use App\Services\TransactionNotificationService;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class AttendanceController extends BaseController
{
    /** Rentang tanggal & kuota koreksi kehadiran untuk form di app (aturan di AttendanceCorrectionService). */
    public function attendance_correction_setting(Request $request)
    {
        $nik = $this->getNik($request->bearerToken());
        $res["message"] = __('domain.attendance_correction_setting_loaded');
        $res["data"] = (new AttendanceCorrectionService())->summary((string)$nik);
        $this->jsonTrue($res);
    }

    public function create_attendance(Request $request)
    {
        $validated = Validator::make($request->all(), [
            "date" => "required",
            "time_in" => "required",
            "time_out" => "required",
        ], [
            "date" => __('request_messages.date_required_5bf0b3'),
            "time_in" => __('request_messages.time_in_date_required_082247'),
            "time_out" => __('request_messages.time_out_type_required_aa14ce'),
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

        // Karyawan harus punya shift kerja (sama dengan validasi cuti / izin)
        if (!(new ShiftService())->has_shift((string)$nik)) {
            $res["message"] = __('domain.shift_not_found_please_contact_hris_0a3b7a');
            $this->jsonFalse($res);
        }

        // Koreksi kehadiran: hari sebelum hari ini, batas hari kerja mundur & jumlah revisi per periode dari setting,
        // dan periode payroll-nya belum diposting
        $refusal = (new AttendanceCorrectionService())->refusal((string)$nik, Carbon::parse($input["date"]));
        if (isset($refusal)) {
            $res["message"] = $refusal;
            $this->jsonFalse($res);
        }

        // Untuk cek dualitas data di trn activity (Ini untuk report)
        $trn_activity_check = TrnActivityModel::with('activity')->where('date', $input["date"])->whereHas('activity', function ($query) {
            $query->whereIn('kategori', ['cuti', 'izin', 'dinas']);
        })->where('nik', $nik)->get();

        // Cuti yang masih aktif (pending / approved, tidak ditolak atau dibatalkan) di tanggal yang sama
        $trn_cuti_detail_check = TrnCutiDetailModel::with(['cuti', 'activity'])->where('date', $input["date"])->whereHas('cuti', function ($query) use ($nik) {
            $query->where('nik', $nik)->whereNull("rejected_at")->whereNull("canceled_at");
        })->get();

        // Izin yang masih aktif (pending / approved) di tanggal yang sama, termasuk izin per jam
        $trn_izin_detail_check = TrnIzinDetailModel::with(['izin', 'activity'])->where('date', $input["date"])->whereHas('izin', function ($query) use ($nik) {
            $query->where('nik', $nik)->whereNull("rejected_at")->whereNull("canceled_at");
        })->get();

        // Perjalanan dinas yang masih aktif (pending / approved) yang mencakup tanggal itu
        $trn_dinas_check = TrnDinasModel::where('nik', $nik)
            ->whereDate('start_date', '<=', $input["date"])->whereDate('end_date', '>=', $input["date"])
            ->whereNull("rejected_at")->whereNull("canceled_at")->get();

        // Perjalanan dinas alur baru (trn_dinas_new) milik karyawan itu, bukan milik pembuat pengajuan
        $trn_dinas_check = $trn_dinas_check->concat(TrnDinasNewModel::active()->where('nik', $nik)
            ->whereDate('start_date', '<=', $input["date"])->whereDate('end_date', '>=', $input["date"])->get());

        $status = fn($trn) => isset($trn?->approved_at) ? "Approved" : "Pending";

        // Satu pesan untuk cuti / izin / dinas yang sudah ada di tanggal itu (activity hasil approval / input HRIS, pengajuan aktif)
        $conflict = $this->conflict_message(collect()
            ->concat($trn_activity_check->map(fn($a) => ["name" => $a->activity?->nama ?? "Leave", "dates" => [$a->date], "status" => "Approved"]))
            ->concat($trn_cuti_detail_check->map(fn($d) => ["name" => $d->activity?->nama ?? "Leave", "dates" => [$d->date], "status" => LeaveSaldoService::status($d->cuti)]))
            ->concat($trn_izin_detail_check->map(fn($d) => ["name" => $d->activity?->nama ?? "Permission", "dates" => [$d->date], "status" => $status($d->izin)]))
            ->concat($trn_dinas_check->map(fn($t) => ["name" => "Business trip", "dates" => [$input["date"]], "status" => $status($t)])));

        if (isset($conflict)) {
            $res["message"] = __('domain.attendance_cannot_be_requested_on_a_day_with_leave_permission_or_a_business__da051a', ['arg1' => ($conflict)]);
            $this->jsonFalse($res);
        }

        // Cek jam beririsan dengan pengajuan attendance lain di tanggal yang sama (termasuk yang
        // masih pending; yang dibatalkan / ditolak tidak dihitung). Bersambung (08:00-12:00 lalu
        // 12:00-17:00) boleh.
        $time_in = Carbon::parse($input["time_in"])->format('H:i:s');
        $time_out = Carbon::parse($input["time_out"])->format('H:i:s');

        if ($time_out <= $time_in) {
            $res["message"] = __('domain.time_out_must_be_after_time_in_bf86cb');
            $this->jsonFalse($res);
        }

        $trn_attendance_check = TrnAttendanceModel::where('nik', $nik)
            ->whereDate('date', Carbon::parse($input["date"])->format('Y-m-d'))
            ->whereNull('canceled_at')->whereNull('rejected_superior_at')->whereNull('rejected_hrd_at')
            ->where(function ($query) use ($time_in, $time_out) {
                $query->where(function ($q) use ($time_in, $time_out) {
                    $q->where('time_in', '<', $time_out)->where('time_out', '>', $time_in);
                })->orWhere(function ($q) use ($time_in, $time_out) {
                    $q->where('time_in', $time_in)->where('time_out', $time_out);
                });
            })->first();

        if (isset($trn_attendance_check)) {
            $res["message"] = __('domain.you_already_have_an_attendance_request_at_this_time_value_value_please_pick__cdc24f', ['arg1' => (substr($trn_attendance_check->time_in, 0, 5)), 'arg2' => (substr($trn_attendance_check->time_out, 0, 5))]);
            $this->jsonFalse($res);
        }

        $trn_attendance = new TrnAttendanceModel();
        $trn_attendance->nik = $nik;
        $trn_attendance->date = $input["date"];
        $trn_attendance->time_in = $input["time_in"];
        $trn_attendance->time_out = $input["time_out"];
        $trn_attendance->deskripsi = $input["deskripsi"];
        $trn_attendance->created_at = Carbon::now();
        $trn_attendance->created_by = $nik;
        $trn_attendance->updated_at = Carbon::now();
        $trn_attendance->updated_by = $nik;
        $trn_attendance->save();

        app(TransactionNotificationService::class)->submitted('attendance', $trn_attendance, (string)$nik);

        $res["message"] = __('domain.attendance_can_be_applied_dca8cd');
        $this->jsonTrue($res);
    }

    public function get_trn_attendance(Request $request)
    {
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        // Terbaru di atas
        $trn_attendance = TrnAttendanceModel::where('nik', $nik)->orderByDesc('created_at')->orderByDesc('id')->get();

        // Siapa yang approve / reject: atasan, lalu HR
        $attendance_by = ['approved_superior_by', 'rejected_superior_by', 'approved_hrd_by', 'rejected_hrd_by', 'cancel_approved_by', 'cancel_rejected_by'];
        $names = $this->names_by($trn_attendance, $attendance_by);

        $shifts = new ShiftService();
        $trn_attendance = $trn_attendance->map(function ($item) use ($attendance_by, $names, $shifts) {

            $status = "Pending";

            if (isset($item->canceled_at)) {
                $status = "Canceled";
            }
            // ditolak HR terpisah dari ditolak atasan (tab "Rejected HR" di mobile, alasan dari HR)
            else if (isset($item->rejected_hrd_at)) {
                $status = "Rejected by HR";
            }
            else if (isset($item->rejected_superior_at)) {
                $status = "Rejected";
            }
            else if (LeaveSaldoService::cancelPending($item)) {
                $status = "Cancel Requested";
            }
            else if (isset($item->approved_hrd_at)) {
                $status = "Approved by HR";
            }
            else if (isset($item->approved_superior_at)) {
                $status = "Approved";
            }

            return [
                "id" => $item->id,
                "date" => $item->date,
                "time_in" => $item->time_in,
                "time_out" => $item->time_out,
                // shift hari itu dan terlambat / pulang awal terhadapnya (approve menulis Terlambat bila late_minutes > 0)
                ...$shifts->timing((string)$item->nik, $item->date, $item->time_in, $item->time_out),
                "deskripsi" => $item->deskripsi,
                "status" => $status,
                "rejected_superior_reason" => $item->rejected_superior_reason,
                "rejected_hrd_reason" => $item->rejected_hrd_reason,
                "canceled_reason" => $item->canceled_reason,
                // Permintaan pembatalan (sudah di-approve): alasan karyawan, dan alasan atasan bila ditolak
                "cancel_requested_at" => $item->cancel_requested_at,
                "cancel_request_reason" => $item->cancel_request_reason,
                "cancel_rejected_reason" => $item->cancel_rejected_reason,
                ...$this->by_names($item, $attendance_by, $names),
                "created_at" => Carbon::parse($item->created_at)->format('Y-m-d H:i:s'),
            ];

        });

        $res["data"] = $trn_attendance;
        $this->jsonTrue($res);
    }

    public function cancel_attendance(Request $request)
    {
        $input = $request->all();

        $token = $request->bearerToken();
        $nik = (string)$this->getNik($token);

        ## Hanya kehadiran milik karyawan yang login
        $trn_attendance = TrnAttendanceModel::where('id', $input["id"] ?? null)->where('nik', $nik)->first();
        if (!isset($trn_attendance)) {
            $res["message"] = __('domain.attendance_not_found_fb4dc3');
            $this->jsonFalse($res);
        }

        ## Yang sudah dibatalkan atau ditolak tidak bisa dibatalkan lagi
        if (isset($trn_attendance->canceled_at) || isset($trn_attendance->rejected_superior_at) || isset($trn_attendance->rejected_hrd_at)) {
            $res["message"] = __('domain.value_has_already_been_processed_d1b41e', ['arg1' => 'Attendance']);
            $this->jsonFalse($res);
        }

        if (LeaveSaldoService::cancelPending($trn_attendance)) {
            $res["message"] = __('domain.cancellation_has_already_been_requested_waiting_for_your_leader_s_approval_231c65');
            $this->jsonFalse($res);
        }

        $reason = $input["reason"] ?? null;

        ## Sudah di-approve atasan: jadi permintaan pembatalan, atasan yang memutuskan. Kehadiran tetap berlaku sampai disetujui.
        ## Gaji bulan itu sudah diposting: tidak bisa dibatalkan (sama seperti approval koreksinya).
        if (isset($trn_attendance->approved_superior_at)) {
            if ((new AttendanceCorrectionService())->isPosted($nik, Carbon::parse($trn_attendance->date))) {
                $res["message"] = __('domain.attendance_cannot_be_canceled_payroll_posted');
                $this->jsonFalse($res);
            }

            $trn_attendance->cancel_requested_at = Carbon::now();
            $trn_attendance->cancel_requested_by = $nik;
            $trn_attendance->cancel_request_reason = $reason;
            $trn_attendance->cancel_rejected_at = null;
            $trn_attendance->cancel_rejected_by = null;
            $trn_attendance->cancel_rejected_reason = null;
            $trn_attendance->updated_at = Carbon::now();
            $trn_attendance->updated_by = $nik;
            $trn_attendance->save();

            app(TransactionNotificationService::class)->cancelRequested('attendance', $trn_attendance, $nik, $reason);
            (new ApprovalEmailService())->send_cancel_request('attendance', (string)$trn_attendance->id);

            $res["message"] = __('domain.cancellation_requested_waiting_for_your_leader_s_approval_842f2a');
            $this->jsonTrue($res);
        }

        ## Belum di-approve: langsung batal (belum ada catatan kehadiran yang ditulis)
        $trn_attendance->canceled_at = Carbon::now();
        $trn_attendance->canceled_by = $nik;
        $trn_attendance->canceled_reason = $reason;
        $trn_attendance->updated_at = Carbon::now();
        $trn_attendance->updated_by = $nik;
        $trn_attendance->save();

        app(TransactionNotificationService::class)->canceled('attendance', $trn_attendance, $nik, $reason);

        $res["message"] = __('domain.attendance_has_been_canceled_e7da43');
        $this->jsonTrue($res);
    }
}
