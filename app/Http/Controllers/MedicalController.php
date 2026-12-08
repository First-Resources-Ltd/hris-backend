<?php

namespace App\Http\Controllers;

use App\Models\BiodataModel;
use App\Models\KeluargaModel;
use App\Models\MedicalExpenseModel;
use App\Models\MedicalTypeModel;
use App\Models\SaldoMedicalUsageModel;
use App\Models\TemplateMedicalDetailModel;
use App\Models\TrnMedicalDetailModel;
use App\Models\TrnMedicalImageModel;
use App\Models\TrnMedicalModel;
use App\Models\User;
use App\Services\ApprovalEmailService;
use App\Services\LeaveSaldoService;
use App\Services\GoldenTicketService;
use App\Services\MedicalSaldoService;
use App\Services\TransactionNotificationService;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class MedicalController extends BaseController
{
    public function get_medical_type(Request $request)
    {
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $biodata = BiodataModel::with('status_nikah')->where('nik', $nik)->first();

        $expense = MedicalExpenseModel::get()->groupBy('kode_medical_type');

        $saldo = app(MedicalSaldoService::class);
        $family = $saldo->family((string)$nik);
        $probation = $saldo->is_probation((string)$nik);

        ## Hanya tipe yang punya saldo aktif dan bisa diklaim sekarang; saldo template memakai aturan baris templatenya
        $medical_type = $saldo->available($biodata)->map(function ($item) use ($expense, $biodata, $saldo, $family, $probation) {
            $patients = $saldo->patients($item, $biodata, $family, $probation);
            $detail = $item["detail"];
            ## Saldo template hanya menanggung expense di whitelist barisnya (kosong = semua expense tipe ini), dengan batasnya
            $cap = isset($detail) ? $detail->expense->keyBy(fn($e) => (string)$e->kode_expense) : collect();
            $expenses = ($expense[$item["type"]->kode] ?? collect())
                ->filter(fn($e) => $cap->isEmpty() || isset($cap[(string)$e->kode]));

            return [
                "id" => $item["type"]->kode,
                "medical_type" => $item["type"]->medical_type,
                "total_plafon" => $item["total_plafon"],
                "total_biaya" => $item["total_biaya"],
                "sisa_plafon" => $item["sisa_plafon"],
                ## Siapa yang boleh jadi pasien: diri sendiri, id keluarga yang boleh, dan alasan bila keluarga tidak boleh
                "allow_self" => $patients["self"],
                "family_ids" => $patients["family"],
                "family_reason" => $patients["reason"],
                ## Gender karyawan yang boleh klaim untuk keluarga: laki_laki / perempuan / semua (null untuk saldo lama)
                "family_by" => $patients["family_by"] ?? null,
                ## family_reason employee_type: tipe karyawan yang boleh klaim keluarga (huruf kecil, mis. ["permanent"])
                "family_types" => $patients["family_types"] ?? [],
                "spouse_only" => !$patients["self"],
                ## Batas biaya kamar per hari untuk prorate rawat inap: saldo template dari batas_biaya_kamar barisnya, saldo lama dari
                ## saldonya (null bila tidak ada batas)
                "plafon_kamar" => isset($detail)
                    ? ($detail->batas_biaya_kamar ?: null)
                    : ($item["type"]->is_propotional == 1 ? $item["saldo"]->first()?->plafon_proporsional : null),
                ## Aturan baris template (null untuk saldo lama)
                "id_template_medical" => $item["saldo"]->first()?->id_template_medical,
                "mode_sharing" => $detail?->mode_sharing,
                "max_klaim" => $detail?->max_klaim,
                "interval_bulan" => $detail?->interval_bulan,
                ## Umur kwitansi maksimal (hari): batas_hari_klaim template (null = tanpa batas), saldo lama 29 hari
                "batas_hari_klaim" => isset($detail) ? $detail->batas_hari_klaim : 29,
                ## Wajib isi jumlah hari: rawat inap / ada batas biaya kamar (prorate kamar), atau ada expense dengan batas per hari
                "butuh_hari" => $item["type"]->is_propotional == 1 || (isset($detail) && (TemplateMedicalDetailModel::butuh_hari($detail) || $detail->batas_biaya_kamar > 0)),
                ## Saldo per pemegang bila mode_sharing per_person (id_keluarga null = karyawan)
                "saldo_per_orang" => $detail?->mode_sharing === 'per_person'
                    ? $item["saldo"]->groupBy(fn($s) => (string)$s->id_keluarga)->map(fn($rows) => [
                        "id_keluarga" => isset($rows->first()->id_keluarga) ? (string)$rows->first()->id_keluarga : null,
                        "total_plafon" => $rows->sum('amount'),
                        "sisa_plafon" => $rows->sum('amount') - $rows->sum('used'),
                    ])->values()
                    : null,
                "expense" => $expenses->map(function ($item) use ($cap) {
                    return [
                        'id' => $item->kode,
                        "expense_name" => $item->nama,
                        "max_amount" => $cap[(string)$item->kode]->max_amount ?? null,
                        "tipe_cap" => $cap[(string)$item->kode]->tipe_cap ?? null,
                    ];
                })->values(),
            ];
        })->filter(fn($t) => $t["allow_self"] || count($t["family_ids"]) > 0)->values(); // tanpa pasien yang boleh: sembunyikan

        $res["data"] = $medical_type;
        $this->jsonTrue($res);
    }

    /** Saldo semua jenis medical untuk layar Medical balance, juga yang sedang tidak bisa diklaim (not_eligible). */
    public function get_medical_balance(Request $request)
    {
        $nik = $this->getNik($request->bearerToken());
        $biodata = BiodataModel::with('status_nikah')->where('nik', $nik)->first();

        $res["data"] = app(MedicalSaldoService::class)->balance($biodata)->map(function ($item) {
            return [
                "id" => $item["type"]->kode,
                "medical_type" => $item["type"]->medical_type,
                "total_plafon" => $item["total_plafon"],
                "total_biaya" => $item["total_biaya"],
                "sisa_plafon" => $item["sisa_plafon"],
                ## not_eligible_reason: empty (saldo habis), frequency (max_klaim / interval_bulan template), gender, married,
                ## waiting, lifetime (aturan saldo lama), max_children (persalinan sudah sampai anak ke-max_anak template)
                "eligible" => $item["not_eligible"] === null,
                "not_eligible_reason" => $item["not_eligible"]["reason"] ?? null,
                "eligible_from" => $item["not_eligible"]["from"] ?? null,
                "id_template_medical" => $item["saldo"]->first()?->id_template_medical,
                "max_klaim" => $item["detail"]?->max_klaim,
                "max_anak" => $item["detail"]?->max_anak,
                "interval_bulan" => $item["detail"]?->interval_bulan,
            ];
        })->values();
        $this->jsonTrue($res);
    }

    public function create_medical(Request $request)
    {
        ## App ESS dalam Bahasa Indonesia mengirim "Karyawan" (label terjemahan); simpan tetap sebagai "Employee"
        $pembayaran_muka = strtolower(trim((string)$request->input('pembayaran_muka')));
        if (in_array($pembayaran_muka, ['karyawan', 'employee'], true)) {
            $request->merge(['pembayaran_muka' => 'Employee']);
        } else if ($pembayaran_muka === 'perusahaan') {
            $request->merge(['pembayaran_muka' => 'Perusahaan']);
        }

        $validated = Validator::make($request->all(), [
            "kode_medical_type" => "required",
            "tgl_dokumen" => "required",
            "pembayaran_muka" => "required|in:Perusahaan,Employee",
            "diagnosa" => "required"
        ], [
            "kode_medical_type" => __('request_messages.medical_type_required_f5c021'),
            "tgl_dokumen" => __('request_messages.document_date_required_084603'),
            "pembayaran_muka" => __('request_messages.downpayment_type_required_a43bcf'),
            "pembayaran_muka.in" => __('request_messages.downpayment_type_must_be_perusahaan_or_employee_243b39'),
            "diagnosa" => __('request_messages.diagnose_note_required_e8b6b9')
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
        $biodata = BiodataModel::with('status_nikah')->where('nik', $nik)->first();

        ## Golden ticket: tahap atasan dilewati (disetujui pemohon sendiri), OM tetap approve. Tanpa review atasan, klaim di atas sisa plafon ditolak, bukan dipotong
        $ticket = app(GoldenTicketService::class)->has_ticket((string)$nik, 'medical');

        ## Tanggal dokumen tidak boleh di masa depan
        $tgl_dokumen = Carbon::parse($input["tgl_dokumen"])->startOfDay();
        if ($tgl_dokumen->gt(Carbon::today())) {
            $res["message"] = __('domain.document_date_cannot_be_in_the_future_c22f63');
            $this->jsonFalse($res);
        }

        $type = MedicalTypeModel::where('kode', $input["kode_medical_type"])->first();
        if (!isset($type)) {
            $res["message"] = __('domain.medical_type_not_found_14625a');
            $this->jsonFalse($res);
        }

        $id_keluarga = empty($input["id_keluarga"]) ? null : $input["id_keluarga"];
        $total_tagihan = array_sum(array_column($input["detail"], "jumlah_klaim"));

        ## Cek Plafon: saldo pasien yang berlaku pada tanggal kwitansi
        $saldo = app(MedicalSaldoService::class);
        $saldo_klaim = $saldo->for_claim((string)$nik, $type->kode, $id_keluarga, $tgl_dokumen->format('Y-m-d'));
        $detail = $saldo->detail_of($saldo_klaim);

        if (isset($detail)) {
            ## Baris template dengan batas biaya kamar (rawat inap): jumlah hari dan biaya kamar per hari wajib, untuk prorate
            if ($detail->batas_biaya_kamar > 0) {
                if (!is_numeric($input["hari"] ?? null) || $input["hari"] <= 0) {
                    $res["message"] = __('domain.total_days_is_required_b39abd');
                    $this->jsonFalse($res);
                }
                if (!is_numeric($input["actual_biaya_kamar"] ?? null) || $input["actual_biaya_kamar"] <= 0) {
                    $res["message"] = __('domain.room_cost_per_day_is_required_a9d3bd');
                    $this->jsonFalse($res);
                }
            }

            ## Saldo template: aturan baris template saldo ini (sama dengan api-hris): batas umur kwitansi, pasien, saldo per orang,
            ## whitelist expense, jumlah & interval klaim, batas per expense, lalu dibatasi sisa saldo
            $total_klaim = TemplateMedicalDetailModel::total_klaim($detail, $saldo_klaim, $biodata, $type->kode, $id_keluarga,
                $tgl_dokumen->format('Y-m-d'), Carbon::today()->format('Y-m-d'), $input["detail"], $input["hari"] ?? null, $reason, $ticket, $input["actual_biaya_kamar"] ?? null);
            if ($total_klaim === null) {
                $res["message"] = $reason;
                $this->jsonFalse($res);
            }
            $medical_type = ["type" => $type, "saldo" => $saldo_klaim];
        } else {
            ## Saldo lama (tanpa template): kwitansi kurang dari 30 hari, aturan mst_medical_type, saldo aktif hari ini
            if ($tgl_dokumen->diffInDays(Carbon::today()) >= 30) {
                $res["message"] = __('domain.the_receipt_must_be_less_than_30_days_old_c3935b');
                $this->jsonFalse($res);
            }

            $medical_type = $saldo->available($biodata, null, $type->kode)->first();
            if (!isset($medical_type)) {
                $res["message"] = $saldo_klaim->isEmpty() ? __('domain.medical_balance_has_not_been_generated_for_this_medical_type_82614c') : __('domain.medical_plafon_criteria_is_not_met_8adc34');
                $this->jsonFalse($res);
            }

            if ($medical_type["sisa_plafon"] <= 0) {
                $res["message"] = __('domain.there_is_rp_0_left_for_claim_76ba98');
                $this->jsonFalse($res);
            }

            ## Pasien harus yang boleh untuk tipe ini (probation hanya diri sendiri, is_spouse / is_child, persalinan)
            $patients = $saldo->patients($medical_type, $biodata, $saldo->family((string)$nik), $saldo->is_probation((string)$nik));
            if (!isset($id_keluarga)) {
                if (!$patients["self"]) {
                    $res["message"] = __('domain.maternity_claims_for_male_employees_must_be_for_your_wife_e97809');
                    $this->jsonFalse($res);
                }
            } else if (!in_array((string)$id_keluarga, $patients["family"], true)) {
                $res["message"] = $patients["reason"] === 'probation'
                    ? __('domain.during_probation_medical_claims_are_for_yourself_only_1ad1db')
                    : __('domain.this_medical_type_cannot_be_claimed_for_this_family_member_a0458a');
                $this->jsonFalse($res);
            }

            ## Prorate: biaya kamar di atas hak kamar per hari → klaim dikali hak / biaya kamar.
            ## Kamar sama atau di bawah hak tidak mengubah klaim (sebelumnya klaim malah naik, mis. ×6).
            $total_klaim = $total_tagihan;
            $plafon_kamar = (float)($medical_type["saldo"]->first()?->plafon_proporsional ?? 0);
            $biaya_kamar = (float)($input["actual_biaya_kamar"] ?? 0);
            if ($type->is_propotional == 1 && $plafon_kamar > 0 && $biaya_kamar > $plafon_kamar) {
                $total_klaim = $total_klaim * $plafon_kamar / $biaya_kamar;
            }
            // trn_medical.klaim_total is an int, the saldo must use the same amount
            $total_klaim = round($total_klaim);
            if ($total_klaim > $medical_type["sisa_plafon"]) {
                if ($ticket) {
                    $res["message"] = __('domain.claim_is_more_than_the_remaining_medical_balance_7be7d0');
                    $this->jsonFalse($res);
                }
                $total_klaim = $medical_type["sisa_plafon"];
            }
        }

        ## Cegah klaim ganda: satu klaim aktif (belum cancel / reject) per tipe, pasien dan tanggal dokumen, berapa pun jumlahnya
        ## (sebelumnya hanya bila total tagihan juga sama, jadi beda Rp 1 lolos). Sama dengan api-hris
        $duplicate = TrnMedicalModel::where('nik', $nik)
            ->where('kode_medical_type', $type->kode)
            ->whereDate('tgl_dokumen', $tgl_dokumen)
            ->when(!isset($id_keluarga), fn($q) => $q->whereNull('id_keluarga'), fn($q) => $q->where('id_keluarga', $id_keluarga))
            ->whereNull('canceled_at')->whereNull('rejected_superior_at')->whereNull('rejected_hrd_at')
            ->first();
        if (isset($duplicate)) {
            $res["message"] = __('domain.a_claim_for_this_type_patient_and_receipt_date_was_already_submitted_no_value_e4a1c7', ['arg1' => ($duplicate->id)]);
            $this->jsonFalse($res);
        }

        ## Insert
        try {
            DB::beginTransaction();

            $generate_id_medical = DB::connection('ess_transaction')->select("SELECT generate_id_medical('".$medical_type["type"]->kode_format."') as id");
            if (count($generate_id_medical) !== 1 || !$generate_id_medical[0]->id) {
                DB::rollBack();
                $res["message"] = __('domain.fail_generate_id_for_medical_please_contract_hris_for_more_information_976a67');
                return $this->jsonFalse($res);
            }
            $trn_medical = new TrnMedicalModel();
            $trn_medical->id = $generate_id_medical[0]->id;
            $trn_medical->nik = $nik;
            $trn_medical->id_keluarga = $id_keluarga;
            $trn_medical->kode_medical_type = $input["kode_medical_type"];
            $trn_medical->tgl_dokumen = $input["tgl_dokumen"];
            $trn_medical->pembayaran_muka = $input["pembayaran_muka"];
            $trn_medical->diagnosa = $input["diagnosa"];
            $trn_medical->hari = $input["hari"];
            $trn_medical->actual_biaya_kamar = $input["actual_biaya_kamar"];
            $trn_medical->klaim_total = $total_klaim;
            $trn_medical->klaim_total_penyesuaian = $total_klaim;
            $trn_medical->created_at = Carbon::now();
            $trn_medical->updated_at = Carbon::now();
            $trn_medical->created_by = $nik;
            $trn_medical->updated_by = $nik;
            $trn_medical->save();

            foreach ($input["detail"] as $detail) {
                $trn_medical_detail = new TrnMedicalDetailModel();
                $trn_medical_detail->id_trn_medical = $generate_id_medical[0]->id;
                $kode_expense = $detail["kode_expense"] ?? $detail["id_expense"] ?? null;
                $expense = MedicalExpenseModel::where('kode', $kode_expense)->first();
                if (!isset($expense)) {
                    DB::rollback();
                    $res["message"] = __('domain.expense_not_found_0a8d8b');
                    $this->jsonFalse($res);
                }
                $trn_medical_detail->kode_expense = $expense->kode;
                $trn_medical_detail->jumlah_klaim = $detail["jumlah_klaim"];
                $trn_medical_detail->deskripsi = $detail["deskripsi"];
                $trn_medical_detail->created_at = Carbon::now();
                $trn_medical_detail->updated_at = Carbon::now();
                $trn_medical_detail->created_by = $nik;
                $trn_medical_detail->updated_by = $nik;
                $trn_medical_detail->save();
            }

            if (isset($input["image"])) {
                foreach ($input["image"] as $image) {
                    if (is_object($image)) {
                        $image = (array) $image;
                    }

                    $nama = $nik.'_'.Carbon::now()->format('Y_m_d_H_i_s_v');
                    $image_path = $this->validate_upload_path($image, $nama, 'medical');

                    $trn_medical_image = new TrnMedicalImageModel();
                    $trn_medical_image->id_trn_medical = $generate_id_medical[0]->id;
                    $trn_medical_image->image_path = $image_path;
                    $trn_medical_image->created_at = Carbon::now();
                    $trn_medical_image->updated_at = Carbon::now();
                    $trn_medical_image->save();
                }
            }

            ## Potong saldo, sekaligus catat last_claim (Frame / Lens)
            $not_taken = app(MedicalSaldoService::class)->consume($trn_medical, $medical_type["saldo"], $total_klaim, (string)$nik);
            if ($not_taken > 0) {
                DB::rollBack();
                $res["message"] = __('domain.medical_plafon_has_changed_please_try_again_1af915');
                $this->jsonFalse($res);
            }

            if ($ticket) {
                // Tahap atasan disetujui pemohon sendiri; tahap OM tetap menunggu
                $trn_medical->approved_superior_at = Carbon::now();
                $trn_medical->approved_superior_by = $nik;
                $trn_medical->save();
            }

            DB::commit();

        } catch (Exception $e) {
            DB::rollBack();
            $res["message"] = __('domain.something_wrong_uploading_medical_8bc9bc');
            $this->jsonFalse($res);
        }

        if ($ticket) {
            // Tidak ke atasan: pemohon diberi tahu, OM di-email seperti setelah approval atasan
            app(TransactionNotificationService::class)->approvedByTicket('medical', $trn_medical);
        } else {
            app(TransactionNotificationService::class)->submitted('medical', $trn_medical, (string)$nik);
            (new ApprovalEmailService())->send_request('medical', (string)$trn_medical->id);
        }

        $res["message"] = __('domain.upload_medical_successful_6d3299');
        $this->jsonTrue($res);
    }

    public function get_trn_medical()
    {
        $nik = $this->getNik(request()->bearerToken());

        $trn_medical = TrnMedicalModel::with([
            'detail.expense',
            'image',
            'medical_type',
            'keluarga',
            'biodata.riwayat_detail_perusahaan.detail_perusahaan.perusahaan',
            'biodata.riwayat_posisi.trn_posisi.posisi',
            'biodata.riwayat_tingkat_jabatan'
        ])->where('nik', $nik)->get();

        // Siapa yang approve / reject: atasan, lalu HR
        $medical_by = ['approved_superior_by', 'rejected_superior_by', 'approved_hrd_by', 'rejected_hrd_by', 'cancel_approved_by', 'cancel_rejected_by'];
        $names = $this->names_by($trn_medical, $medical_by);

        // Hak kamar per hari dari saldo yang dipakai klaim (untuk menjelaskan prorate rawat inap)
        $usages = SaldoMedicalUsageModel::with('saldo')->whereIn('id_trn_medical', $trn_medical->pluck('id')->all())->get();
        $plafon_kamar = $usages->groupBy('id_trn_medical')->map(function ($u) {
            $saldo = $u->first()->saldo;
            // Saldo template: batas_biaya_kamar baris templatenya, saldo lama: plafon_proporsional saldonya
            return isset($saldo->id_template_medical_detail) ? (TemplateMedicalDetailModel::plafon_kamar(collect([$saldo])) ?: null) : ($saldo?->plafon_proporsional ?: null);
        });

        $titles = \App\Support\PositionName::forNiks([$nik]); // alias of the node they hold, else the position name

        $trn_medical = $trn_medical->map(function ($item) use ($medical_by, $names, $plafon_kamar, $titles) {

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
                "kode" => (string) $item->kode_medical_type,
                "medical_type" => $item->medical_type?->medical_type,
                "id_keluarga" => isset($item->id_keluarga) ? (string) $item->id_keluarga : null,
                "nama_pasien" => isset($item->keluarga) ? $item->keluarga->nama_keluarga : $item->biodata->nama,
                "hubungan_keluarga" => isset($item->keluarga) ? $item->keluarga->relasi : null,
                "nama_perusahaan" => $item->biodata->riwayat_detail_perusahaan?->detail_perusahaan?->perusahaan?->nama,
                "tingkat_jabatan" => $item->biodata->riwayat_tingkat_jabatan?->kode_tingkat_jabatan,
                "nama_jabatan" => $titles[(string)$item->nik] ?? $item->biodata->riwayat_posisi?->trn_posisi?->posisi?->nama,
                "tgl_dokumen" => $item->tgl_dokumen,
                "pembayaran_muka" => $item->pembayaran_muka,
                "diagnosa" => $item->diagnosa,
                "hari" => $item->hari,
                "actual_biaya_kamar" => $item->actual_biaya_kamar,
                "plafon_kamar" => $plafon_kamar[$item->id] ?? null,
                "klaim_total" => $item->klaim_total,
                "klaim_total_penyesuaian" => $item->klaim_total_penyesuaian,
                "status" => $status,
                "rejected_superior_reason" => $item->rejected_superior_reason,
                "rejected_hrd_reason" => $item->rejected_hrd_reason,
                "canceled_reason" => $item->canceled_reason,
                // Permintaan pembatalan (sudah di-approve): alasan karyawan, dan alasan atasan bila ditolak
                "cancel_requested_at" => $item->cancel_requested_at,
                "cancel_request_reason" => $item->cancel_request_reason,
                "cancel_rejected_reason" => $item->cancel_rejected_reason,
                ...$this->by_names($item, $medical_by, $names),
                "created_at" => Carbon::parse($item->created_at)->format('Y-m-d H:i:s'),
                "detail" => $item->detail->map(function ($item) {
                    return [
                        "id" => $item->id,
                        "id_expense" => $item->kode_expense,
                        "expense" => $item->expense?->nama,
                        "jumlah_klaim" => (string) $item->jumlah_klaim,
                        "deskripsi" => $item->deskripsi
                    ];
                }),
                "image" => $item->image->pluck('image_path')
            ];
        });

        $res["data"] = $trn_medical;
        $this->jsonTrue($res);
    }

    public function cancel_medical(Request $request)
    {
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $input = $request->all();

        ## Hanya klaim milik karyawan yang login
        $trn_medical = TrnMedicalModel::with('medical_type')->where('id', $input["id"] ?? null)->where('nik', $nik)->first();
        if (!isset($trn_medical)) {
            $res["message"] = __('domain.medical_not_found_113de1');
            $this->jsonFalse($res);
        }

        ## Klaim yang sudah dibatalkan atau ditolak tidak bisa dibatalkan lagi
        if (isset($trn_medical->canceled_at) || isset($trn_medical->rejected_superior_at) || isset($trn_medical->rejected_hrd_at)) {
            $res["message"] = __('domain.value_has_already_been_processed_d1b41e', ['arg1' => 'Medical']);
            $this->jsonFalse($res);
        }

        if (LeaveSaldoService::cancelPending($trn_medical)) {
            $res["message"] = __('domain.cancellation_has_already_been_requested_waiting_for_your_leader_s_approval_231c65');
            $this->jsonFalse($res);
        }

        ## Sudah di-approve atasan (juga setelah HR): jadi permintaan pembatalan, atasan yang memutuskan. Klaim tetap berlaku dan
        ## saldo belum kembali sampai atasan menyetujui.
        if (isset($trn_medical->approved_superior_at)) {
            $reason = $input["reason"] ?? null;

            $trn_medical->cancel_requested_at = Carbon::now();
            $trn_medical->cancel_requested_by = $nik;
            $trn_medical->cancel_request_reason = $reason;
            $trn_medical->cancel_rejected_at = null;
            $trn_medical->cancel_rejected_by = null;
            $trn_medical->cancel_rejected_reason = null;
            $trn_medical->updated_at = Carbon::now();
            $trn_medical->updated_by = $nik;
            $trn_medical->save();

            app(TransactionNotificationService::class)->cancelRequested('medical', $trn_medical, (string)$nik, $reason);
            (new ApprovalEmailService())->send_cancel_request('medical', (string)$trn_medical->id);

            $res["message"] = __('domain.cancellation_requested_waiting_for_your_leader_s_approval_842f2a');
            $this->jsonTrue($res);
        }

        try {

            DB::beginTransaction();

            ## Kembalikan saldo, sekaligus hapus last_claim (Frame / Lens)
            app(MedicalSaldoService::class)->release($trn_medical, (string)$nik);

            $trn_medical->canceled_at = Carbon::now();
            $trn_medical->canceled_by = $nik;
            $trn_medical->canceled_reason = $input["reason"];
            $trn_medical->updated_at = Carbon::now();
            $trn_medical->updated_by = $nik;
            $trn_medical->save();

            DB::commit();

        } catch (Exception $e) {
            DB::rollBack();
            $res["message"] = __('domain.cannot_cancel_medical_14c3e4');
            $this->jsonFalse($res);
        }

        app(TransactionNotificationService::class)->canceled('medical', $trn_medical, (string)$nik, $input["reason"] ?? null);

        $res["message"] = __('domain.medical_has_been_canceled_827e6b');
        $this->jsonTrue($res);
    }
}
