<?php

namespace App\Services;

use App\Models\TrnActivityModel;
use App\Models\TrnDinasModel;
use App\Models\TrnDinasNewModel;
use Carbon\Carbon;
use Exception;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * The superior's decision on the cancellation request of an approved cuti / izin (LeaveController::cancel_leave records the request).
 * Moved out of GeneralController::decide_cancel so the app endpoints and the approval email link share one set of rules. It answers
 * with the message to show, or throws ApprovalRefusal. It never ends the process.
 *
 * Approve: canceled_* is filled (the saldo comes back because it is counted from the requests that are not canceled) and the
 * trn_activity rows of those dates are removed. Reject: cancel_rejected_*, the cuti / izin stays approved. A cuti / izin that has
 * started cannot have its cancellation approved, it can only be rejected.
 */
class LeaveCancellationService
{
    /**
     * @param 'cuti'|'izin' $type
     *
     * @throws ApprovalRefusal
     */
    public function decide(string $type, Model $trn, string $nik, bool $approve, ?string $reason = null): string
    {
        if (! app(RequestDecisionService::class)->is_superior_of($trn, $nik)) {
            throw new ApprovalRefusal(__('domain.only_the_employee_s_leader_can_decide_this_cancellation_2474e3'), 403);
        }

        $details = $type == "cuti" ? $trn->load('cuti_detail')->cuti_detail : $trn->load('izin_detail')->izin_detail;
        $dates = $details->pluck('date')->map(fn ($d) => Carbon::parse($d)->format('Y-m-d'))->unique()->values();

        if (! $approve) {
            $trn->cancel_rejected_at = Carbon::now();
            $trn->cancel_rejected_by = $nik;
            $trn->cancel_rejected_reason = $reason;
            $trn->updated_at = Carbon::now();
            $trn->updated_by = $nik;
            $trn->save();

            app(TransactionNotificationService::class)->cancelRejected($type, $trn, $nik, $reason);

            return __('domain.value_cancellation_rejected_it_stays_approved_409e33', ['arg1' => RequestDecisionService::LABELS[$type]]);
        }

        if ($dates->isNotEmpty() && Carbon::parse($dates->min())->lte(Carbon::today())) {
            throw new ApprovalRefusal(__('domain.this_value_has_already_started_so_the_cancellation_can_no_longer_be_approved_fc81c1', ['arg1' => strtolower(RequestDecisionService::LABELS[$type])]));
        }

        if ($type == "cuti" && isset($trn->approved_final_at) && app(LeaveSaldoService::class)->needsFinalApproval($trn)) {
            throw new ApprovalRefusal(__('domain.unpaid_leave_that_has_been_fully_approved_cannot_be_canceled_the_salary_dedu_aeccce'));
        }

        try {
            DB::beginTransaction();

            $trn->cancel_approved_at = Carbon::now();
            $trn->cancel_approved_by = $nik;
            $trn->canceled_at = Carbon::now();
            $trn->canceled_by = $trn->cancel_requested_by;
            $trn->canceled_reason = $trn->cancel_request_reason;
            $trn->updated_at = Carbon::now();
            $trn->updated_by = $nik;
            $trn->save();

            // plafon yang kembali kosong dipakai dulu untuk hari pinjam pengajuan lain
            if ($type == "cuti") {
                app(LeaveSaldoService::class)->rebalance((string)$trn->nik);
            }

            // Catatan absensi cuti / izin di tanggal itu (ditulis saat approval) ikut dihapus. Cuti saat dinas menimpa catatan
            // dinas, jadi tanggal yang masih dalam dinas yang berlaku dikembalikan ke dinas.
            $dinas = $dates->isEmpty() ? collect() : TrnDinasModel::where('nik', $trn->nik)->whereNotNull('approved_at')->whereNull('rejected_at')->whereNull('canceled_at')
                ->where('start_date', '<=', $dates->max())->where('end_date', '>=', $dates->min())->get();

            // Trip alur baru: hanya yang pernah disetujui final (OM) yang punya catatan dinas; sampai hari pulang aktual bila sudah ditutup
            if ($dates->isNotEmpty()) {
                $dinas = $dinas->concat(TrnDinasNewModel::active()->everApprovedFinal()->where('nik', $trn->nik)
                    ->where('start_date', '<=', $dates->max())->whereRaw('LEAST(end_date, COALESCE(actual_return_date, end_date)) >= ?', [$dates->min()])->get()
                    ->each(fn ($d) => $d->end_date = $d->attendance_end));
            }

            TrnActivityModel::where('nik', $trn->nik)->whereIn('date', $dates->all())
                ->whereHas('activity', fn ($query) => $query->where('kategori', $type))->get()->each(function ($activity) use ($dinas, $nik) {
                    $day = Carbon::parse($activity->date)->format('Y-m-d');
                    $trip = $dinas->first(fn ($d) => Carbon::parse($d->start_date)->format('Y-m-d') <= $day && Carbon::parse($d->end_date)->format('Y-m-d') >= $day);

                    if (isset($trip)) {
                        $activity->kode_activity = $trip->kode_activity;
                        $activity->updated_at = Carbon::now();
                        $activity->updated_by = $nik;
                        $activity->save();
                    } else {
                        $activity->delete();
                    }
                });

            DB::commit();
        } catch (Exception $e) {
            DB::rollBack();
            throw new ApprovalRefusal(__('domain.error_approving_cancellation_0b0799'));
        }

        app(TransactionNotificationService::class)->cancelApproved($type, $trn, $nik);

        return __('domain.value_cancellation_approved_e119eb', ['arg1' => RequestDecisionService::LABELS[$type]]);
    }
}
