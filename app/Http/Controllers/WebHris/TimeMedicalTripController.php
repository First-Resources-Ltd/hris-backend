<?php

namespace App\Http\Controllers\WebHris;

use App\Http\Controllers\BaseController;
use App\Models\ActivityModel;
use App\Models\BiodataModel;
use App\Models\LogGenerateMedicalModel;
use App\Models\TemplateMedicalModel;
use App\Models\TrnActivityModel;
use App\Models\TrnCutiModel;
use App\Models\TrnIzinDetailModel;
use App\Models\TrnMedicalModel;
use App\Models\TrnPlafonCutiModel;
use Carbon\Carbon;
use DateTime;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

## New web-hris, group Leave / Time / Medical / Business trip: read endpoints the existing API has only per employee
## (or not at all) and two small workflow actions. Existing tables only.
class TimeMedicalTripController extends BaseController
{
    ## Leave balances (trn_plafon_cuti) that start in [tahun], every employee. terpakai = leave days of requests that are not
    ## canceled or rejected, as in ESSTransaksiController::get_plafon_cuti.
    public function leave_balance(Request $request): void
    {
        $tahun = $this->tahun($request);
        if ($tahun === null) {
            $this->jsonFalse(['message' => 'Tahun is invalid!']);
            return;
        }

        $plafon = TrnPlafonCutiModel::with('detail.trn_cuti')->whereYear('date', $tahun)->orderBy('nik')->get();
        $nama = BiodataModel::whereIn('nik', $plafon->pluck('nik')->unique()->values()->all())->pluck('nama', 'nik')->all();

        $data = $plafon->map(function ($item) use ($nama): array {
            $terpakai = $item->detail->filter(function ($detail): bool {
                return isset($detail->trn_cuti) && !isset($detail->trn_cuti->canceled_at) && !isset($detail->trn_cuti->rejected_at);
            })->count();

            return [
                'id' => $item->id,
                'nik' => (string)$item->nik,
                'nama' => $nama[$item->nik] ?? null,
                'date' => $item->date,
                'exp_date' => $item->exp_date,
                'amount' => (int)$item->amount,
                'loan_amount' => $item->loan_amount,
                'terpakai' => $terpakai,
                'sisa' => (int)$item->amount - $terpakai,
            ];
        })->values()->all();

        $this->jsonTrue(['tahun' => $tahun, 'data' => $data]);
    }

    ## Leave (trn_cuti) and permit (trn_izin) requests of every employee with a date in [tahun], newest first.
    ## status as in the ESS app (LeaveSaldoService::status): Pending, Approved Leader, Approved, Rejected, Canceled, Cancel Requested.
    public function leave_transactions(Request $request): void
    {
        $tahun = $this->tahun($request);
        if ($tahun === null) {
            $this->jsonFalse(['message' => 'Tahun is invalid!']);
            return;
        }

        $cuti = TrnCutiModel::with('detail')
            ->whereHas('detail', fn($query) => $query->whereYear('date', $tahun))
            ->get()
            ->map(fn($item): array => $this->leave_row('cuti', $item, collect($item->detail)));

        $izin_detail = new TrnIzinDetailModel();
        $izin_table = preg_replace('/trn_izin_detail$/', 'trn_izin', $izin_detail->getTable());
        $detail = TrnIzinDetailModel::whereYear('date', $tahun)->get();
        $header = DB::connection($izin_detail->getConnectionName())->table($izin_table)
            ->whereIn('id', $detail->pluck('id_header')->unique()->values()->all())->get();
        $by_header = $detail->groupBy('id_header');
        $izin = $header->map(fn($item): array => $this->leave_row('izin', $item, $by_header[$item->id] ?? collect()));

        $rows = $cuti->concat($izin);
        $activity = ActivityModel::pluck('nama', 'kode')->all();
        $nama = BiodataModel::whereIn('nik', $rows->pluck('nik')->unique()->values()->all())->pluck('nama', 'nik')->all();
        $data = $rows->map(fn(array $row): array => $row + [
            'nama' => $nama[$row['nik']] ?? null,
            'activity' => collect(explode(', ', $row['kode_activity']))->map(fn(string $kode): ?string => $activity[$kode] ?? null)->filter()->implode(', '),
        ])
            ->sortByDesc('created_at')->values()->all();

        $this->jsonTrue(['tahun' => $tahun, 'data' => $data]);
    }

    ## Cancels a leave / permit request that nobody has approved yet (the ESS rule: a pending request is canceled at once
    ## and the balance comes back by itself, because balances only count requests that are not canceled).
    public function cancel_leave(Request $request): void
    {
        $type = (string)$request->input('type', '');
        $id = $request->input('id', '');
        $reason = trim((string)$request->input('reason', ''));
        if (!in_array($type, ['cuti', 'izin'], true) || !is_scalar($id) || (string)$id === '' || $reason === '') {
            $this->jsonFalse(['message' => 'Type (cuti / izin), id and reason are required!']);
            return;
        }

        if ($type === 'cuti') {
            $query = TrnCutiModel::query()->getQuery();
        } else {
            $izin_detail = new TrnIzinDetailModel();
            $query = DB::connection($izin_detail->getConnectionName())
                ->table((string)preg_replace('/trn_izin_detail$/', 'trn_izin', $izin_detail->getTable()));
        }

        $row = (clone $query)->where('id', $id)->first();
        if (!$row) {
            $this->jsonFalse(['message' => 'Leave request not found']);
            return;
        }
        if (isset($row->canceled_at) || isset($row->rejected_at) || isset($row->approved_at) || isset($row->approved_final_at)) {
            $this->jsonFalse(['message' => 'Only a pending request can be canceled here; an approved request is canceled through the employee\'s cancel request']);
            return;
        }

        $nik = (string)$this->getNik($request->bearerToken());
        $now = Carbon::now()->format('Y-m-d H:i:s');
        (clone $query)->where('id', $id)->update([
            'canceled_at' => $now, 'canceled_by' => $nik, 'canceled_reason' => $reason, 'updated_at' => $now, 'updated_by' => $nik,
        ]);

        $this->jsonTrue(['message' => 'Leave request canceled successfully']);
    }

    ## Attendance rows (trn_activity) between [from] and [to] (default: the last 31 days), every employee.
    public function attendance(Request $request): void
    {
        $to = (string)$request->input('to', '');
        $from = (string)$request->input('from', '');
        $to = $this->valid_date($to) ? $to : Carbon::today()->format('Y-m-d');
        $from = $this->valid_date($from) ? $from : Carbon::parse($to)->subDays(31)->format('Y-m-d');

        $rows = TrnActivityModel::with('activity')->whereBetween('date', [$from, $to])
            ->orderByDesc('date')->orderBy('nik')->get();
        $nama = BiodataModel::whereIn('nik', $rows->pluck('nik')->unique()->values()->all())->pluck('nama', 'nik')->all();

        $data = $rows->map(fn($item): array => [
            'id' => $item->id,
            'nik' => (string)$item->nik,
            'nama' => $nama[$item->nik] ?? null,
            'date' => Carbon::parse($item->date)->format('Y-m-d'),
            'time_in' => $item->time_in,
            'time_out' => $item->time_out,
            'kode_activity' => $item->kode_activity,
            'activity' => $item->activity?->nama,
            'updated_at' => $item->updated_at ? Carbon::parse($item->updated_at)->format('Y-m-d H:i:s') : null,
            'updated_by' => $item->updated_by,
        ])->values()->all();

        $this->jsonTrue(['from' => $from, 'to' => $to, 'data' => $data]);
    }

    ## Medical claims of every employee with a document date in [tahun] (trn_medical_ongoing only lists the claims waiting
    ## for HR and trn_medical only the signed-in employee's own). status: Waiting Superior, Waiting HR, Approved, Rejected, Canceled.
    public function medical_claims(Request $request): void
    {
        $tahun = $this->tahun($request);
        if ($tahun === null) {
            $this->jsonFalse(['message' => 'Tahun is invalid!']);
            return;
        }

        $claims = TrnMedicalModel::with([
            'image',
            'medical_type',
            'keluarga',
            'biodata.riwayat_detail_perusahaan.detail_perusahaan.perusahaan',
            'biodata.riwayat_tingkat_jabatan',
            'biodata.riwayat_posisi.trn_posisi.posisi',
        ])->whereYear('tgl_dokumen', $tahun)->orderByDesc('created_at')->get();

        $data = $claims->map(function ($item): array {
            $status = match (true) {
                isset($item->canceled_at) => 'Canceled',
                isset($item->rejected_hrd_at), isset($item->rejected_superior_at) => 'Rejected',
                isset($item->approved_hrd_at) => 'Approved',
                isset($item->approved_superior_at) => 'Waiting HR',
                default => 'Waiting Superior',
            };

            return [
                'id' => (string)$item->id,
                'nik' => (string)$item->nik,
                'nama' => $item->biodata?->nama,
                'kode_medical_type' => $item->kode_medical_type,
                'medical_type' => $item->medical_type?->medical_type,
                'id_keluarga' => $item->id_keluarga,
                'nama_pasien' => $item->keluarga?->nama_keluarga ?? $item->biodata?->nama,
                'hubungan_keluarga' => $item->keluarga?->relasi,
                'nama_perusahaan' => $item->biodata?->riwayat_detail_perusahaan?->detail_perusahaan?->perusahaan?->nama,
                'tingkat_jabatan' => $item->biodata?->riwayat_tingkat_jabatan?->kode_tingkat_jabatan,
                'nama_jabatan' => $item->biodata?->riwayat_posisi?->trn_posisi?->posisi?->nama,
                'tgl_dokumen' => $item->tgl_dokumen,
                'pembayaran_muka' => $item->pembayaran_muka,
                'diagnosa' => $item->diagnosa,
                'hari' => $item->hari,
                'actual_biaya_kamar' => $item->actual_biaya_kamar,
                'klaim_total' => $item->klaim_total,
                'klaim_total_penyesuaian' => $item->klaim_total_penyesuaian,
                'rejected_reason' => $item->rejected_hrd_reason ?? $item->rejected_superior_reason,
                'canceled_reason' => $item->canceled_reason,
                'status' => $status,
                'image' => $item->image->pluck('image_path')->values()->all(),
                'created_at' => $item->created_at ? Carbon::parse($item->created_at)->format('Y-m-d H:i:s') : null,
                'updated_at' => $item->updated_at ? Carbon::parse($item->updated_at)->format('Y-m-d H:i:s') : null,
                'created_by' => $item->created_by,
                'updated_by' => $item->updated_by,
            ];
        })->values()->all();

        $this->jsonTrue(['tahun' => $tahun, 'data' => $data]);
    }

    ## Un-posts a medical re-generate run (trigger regenerate) through TemplateMedicalModel::unposting_regenerate, the same
    ## routine PCN unposting uses. A yearly generate (manual / cron) cannot be un-posted.
    public function unpost_log_generate_medical(Request $request): void
    {
        $id = $request->input('id', '');
        if (!is_scalar($id) || (string)$id === '') {
            $this->jsonFalse(['message' => 'ID is required!']);
            return;
        }

        $log = LogGenerateMedicalModel::where('id', $id)->first();
        if (!$log) {
            $this->jsonFalse(['message' => 'Log generate medical not found']);
            return;
        }
        if ($log->trigger !== 'regenerate' || !isset($log->referensi)) {
            $this->jsonFalse(['message' => 'Only a re-generate run can be unposted']);
            return;
        }
        if (isset($log->unposted_at)) {
            $this->jsonFalse(['message' => 'This run has already been unposted']);
            return;
        }

        $nik = (string)$this->getNik($request->bearerToken());
        $connection = DB::connection('ess_transaction');
        $reason = null;
        try {
            $connection->beginTransaction();
            if (!TemplateMedicalModel::unposting_regenerate($log->referensi, $nik, $reason)) {
                $connection->rollBack();
                $this->jsonFalse(['message' => (string)$reason]);
                return;
            }
            $connection->commit();
        } catch (Throwable $e) {
            $connection->rollBack();
            Log::error($e);
            $this->jsonFalse(['message' => 'Failed to unpost medical re-generate']);
            return;
        }

        $this->jsonTrue(['message' => 'Medical re-generate unposted successfully']);
    }

    private function leave_row(string $type, mixed $item, Collection $detail): array
    {
        $dates = $detail->pluck('date')->map(fn($date): string => Carbon::parse($date)->format('Y-m-d'))->sort()->values();
        $status = match (true) {
            isset($item->canceled_at) => 'Canceled',
            isset($item->rejected_at) => 'Rejected',
            isset($item->cancel_requested_at) && !isset($item->cancel_rejected_at) => 'Cancel Requested',
            isset($item->approved_final_at), $type === 'izin' && isset($item->approved_at) => 'Approved',
            isset($item->approved_at) => 'Approved Leader',
            default => 'Pending',
        };

        return [
            'id' => (string)$item->id,
            'type' => $type,
            'nik' => (string)$item->nik,
            'kode_activity' => $detail->pluck('kode_activity')->filter()->unique()->implode(', '),
            'start_date' => $dates->first(),
            'end_date' => $dates->last(),
            'jumlah' => $dates->count(),
            'start_time' => $detail->pluck('start_time')->filter()->min(),
            'end_time' => $detail->pluck('end_time')->filter()->max(),
            'reason' => $item->reason ?? null,
            'status' => $status,
            'rejected_reason' => $item->rejected_reason ?? null,
            'canceled_reason' => $item->canceled_reason ?? null,
            'created_at' => $item->created_at ? Carbon::parse($item->created_at)->format('Y-m-d H:i:s') : null,
            'updated_at' => $item->updated_at ? Carbon::parse($item->updated_at)->format('Y-m-d H:i:s') : null,
            'created_by' => $item->created_by ?? null,
            'updated_by' => $item->updated_by ?? null,
        ];
    }

    private function tahun(Request $request): ?int
    {
        $tahun = (string)$request->input('tahun', '');
        if ($tahun === '') {
            return Carbon::now()->year;
        }

        return preg_match('/^\d{4}$/', $tahun) ? (int)$tahun : null;
    }

    private function valid_date(string $value): bool
    {
        $date = DateTime::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value;
    }
}
