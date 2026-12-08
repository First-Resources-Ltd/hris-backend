<?php

namespace App\Services;

use App\Models\TrnActivityModel;
use App\Models\TrnCutiModel;
use App\Models\TrnIzinModel;
use Carbon\Carbon;

/**
 * Data writes of a cuti / izin approval, shared by GeneralController::trn_approved and the golden ticket path.
 * The caller owns the transaction, the guards, the notification and the response.
 */
class LeaveApprovalService
{
    /**
     * Superior stage when approved_at is still empty. With $final the final approval is filled too and one
     * trn_activity row per cuti_detail is written, overwriting an existing row of that date.
     * Needs cuti_detail loaded when $final is true.
     */
    public function approve_cuti(TrnCutiModel $trn, string $actor, bool $final): void
    {
        if (! isset($trn->approved_at)) {
            $trn->approved_at = Carbon::now();
            $trn->approved_by = $actor;
        }

        if ($final) {
            $trn->approved_final_at = Carbon::now();
            $trn->approved_final_by = $actor;

            // Disalin per hari dari pengajuan: potong gaji tercatat dengan activity cuti tidak dibayar
            foreach ($trn->cuti_detail as $detail) {
                $new = false;
                /** @var ?TrnActivityModel $trn_activity */
                $trn_activity = TrnActivityModel::where('nik', $trn->nik)->where('date', $detail->date)->first();
                if (! isset($trn_activity)) {
                    $new = true;
                    $trn_activity = new TrnActivityModel();
                }

                $trn_activity->nik = $trn->nik;
                $trn_activity->kode_activity = $detail->kode_activity;
                $trn_activity->date = $detail->date;
                if ($new) {
                    $trn_activity->created_at = Carbon::now();
                    $trn_activity->created_by = $actor;
                }
                $trn_activity->updated_at = Carbon::now();
                $trn_activity->updated_by = $actor;
                $trn_activity->save();
            }
        }

        $trn->updated_at = Carbon::now();
        $trn->updated_by = $actor;
        $trn->save();
    }

    /** Rejects a cuti or izin. The balance is computed from requests that are not rejected; borrowed days of other cuti move into the freed plafon. */
    public function reject(TrnCutiModel|TrnIzinModel $trn, string $actor, ?string $reason): void
    {
        $trn->rejected_at = Carbon::now();
        $trn->rejected_by = $actor;
        $trn->rejected_reason = $reason;
        $trn->updated_at = Carbon::now();
        $trn->updated_by = $actor;
        $trn->save();

        // plafon yang kembali kosong dipakai dulu untuk hari pinjam pengajuan lain
        if ($trn instanceof TrnCutiModel) {
            app(LeaveSaldoService::class)->rebalance((string)$trn->nik);
        }
    }

    /**
     * When $kode_activity is given, writes one trn_activity row per izin_detail and skips dates that already
     * have a row. Then fills approved_at / approved_by.
     */
    public function approve_izin(TrnIzinModel $trn, string $actor, ?string $kode_activity): void
    {
        if (isset($kode_activity)) {
            $trn->loadMissing('izin_detail');

            foreach ($trn->izin_detail as $detail) {
                $trn_activity = TrnActivityModel::where('nik', $trn->nik)->where('date', $detail->date)->first();
                if (isset($trn_activity)) {
                    continue;
                }
                $trn_activity = new TrnActivityModel();
                $trn_activity->nik = $trn->nik;
                $trn_activity->kode_activity = $kode_activity;
                $trn_activity->date = $detail->date;
                $trn_activity->created_at = Carbon::now();
                $trn_activity->created_by = $actor;
                $trn_activity->updated_at = Carbon::now();
                $trn_activity->updated_by = $actor;
                $trn_activity->save();
            }
        }

        $trn->approved_at = Carbon::now();
        $trn->approved_by = $actor;
        $trn->updated_at = Carbon::now();
        $trn->updated_by = $actor;
        $trn->save();
    }
}
