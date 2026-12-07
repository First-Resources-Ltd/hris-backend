<?php

namespace App\Http\Controllers\WebHris;

use App\Http\Controllers\BaseController;
use App\Models\TingkatPeringatanDetailModel;
use App\Models\TrnPCNModel;
use App\Models\TrnRiwayatPosisiModel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Read endpoints for the new web-hris Personnel screens that have no list endpoint yet. Existing tables only.
 */
class PersonnelController extends BaseController
{
    /** GET personnel/tingkat_peringatan_detail: every warning level x violation pair (mst_tingkat_peringatan_detail) with names. */
    public function tingkat_peringatan_detail(Request $request): void
    {
        $rows = TingkatPeringatanDetailModel::with(['tingkat_peringatan', 'pelanggaran'])->orderBy('id')->get()
            ->map(function (TingkatPeringatanDetailModel $item): array {
                return [
                    'id' => $item->id,
                    'kode_tingkat_peringatan' => $item->kode_tingkat_peringatan,
                    'nama_tingkat_peringatan' => $item->tingkat_peringatan?->nama,
                    'kode_pelanggaran' => $item->kode_pelanggaran,
                    'nama_pelanggaran' => $item->pelanggaran?->nama,
                ];
            })->values()->all();

        $this->jsonTrue(['data' => $rows]);
    }

    /** GET personnel/pcn_type: the PCN types the database accepts (enum of trn_pcn.tipe_pcn). Read only: a new type needs a column change. */
    public function pcn_type(Request $request): void
    {
        $model = new TrnPCNModel();
        /** @var array<int, object> $columns */
        $columns = DB::connection($model->getConnectionName())->select('SHOW COLUMNS FROM '.$model->getTable()." LIKE 'tipe_pcn'");
        /** @var array<int, string> $values */
        $values = [];
        if (isset($columns[0]) && preg_match_all("/'((?:[^'\\\\]|\\\\.)*)'/", (string) $columns[0]->Type, $match)) {
            $values = $match[1];
        }

        $rows = array_map(function (string $value): array {
            return ['kode' => $value, 'nama' => ucwords(strtolower($value)), 'aktif' => 1];
        }, $values);

        $this->jsonTrue(['data' => $rows]);
    }

    /** GET personnel/location_history?nik=: work (physical) location of each position period, from trn_riwayat_posisi -> trn_posisi -> trn_department. */
    public function location_history(Request $request): void
    {
        $nik = trim((string) $request->query('nik', ''));

        $rows = TrnRiwayatPosisiModel::with(['biodata', 'trn_posisi.trn_department.lokasi'])
            ->when($nik !== '', function ($query) use ($nik): void {
                $query->where('nik', $nik);
            })->orderBy('nik')->orderBy('tanggal_awal')->get()
            ->map(function (TrnRiwayatPosisiModel $item): array {
                $department = $item->trn_posisi?->trn_department;
                $awal = $item->getRawOriginal('tanggal_awal');
                $akhir = $item->getRawOriginal('tanggal_akhir');

                return [
                    'id' => $item->id,
                    'nik' => $item->nik,
                    'nama' => $item->biodata?->nama,
                    'kode_lokasi_fisik' => $department?->kode_lokasi,
                    'nama_lokasi' => $department?->lokasi?->nama,
                    'tanggal_mulai' => $awal && $awal !== '0000-00-00' ? substr((string) $awal, 0, 10) : null,
                    'tanggal_akhir' => $akhir && $akhir !== '0000-00-00' ? substr((string) $akhir, 0, 10) : null,
                    'created_by' => $item->created_by,
                    'created_at' => $item->getRawOriginal('created_at'),
                    'updated_at' => $item->getRawOriginal('updated_at'),
                ];
            })->values()->all();

        $this->jsonTrue(['data' => $rows]);
    }
}
