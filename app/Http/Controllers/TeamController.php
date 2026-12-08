<?php

namespace App\Http\Controllers;

use App\Http\Resources\EmployeeResource;
use Illuminate\Support\Facades\DB;

class TeamController extends BaseController
{
    /**
     * Ported from informance's TeamController::get_employee_nik.
     * hr_master_2026 replaced trn_riwayat_pekerjaan with trn_riwayat_posisi / trn_riwayat_tingkat_jabatan,
     * so jabatan & lokasi are resolved through trn_posisi -> trn_department; the output shape stays the same.
     */
    public function get_employee_nik($nik)
    {
        $hr_mst = resolve('db_prefix') . resolve('db_hr_master');
        $hr_trn = resolve('db_prefix') . resolve('db_hr_transaksi');

        $query = "SELECT
            CAST(rp.id AS CHAR) AS `id_job_history`,
            bio.nik,
            bio.nama AS `nama`,
            bio.email_pribadi,
            bio.email_kantor,
            bio.jenis_kelamin AS `jenis_kelamin`,
            IF(bio.tanggal_lahir IS NULL OR bio.tanggal_lahir = '0000-00-00', '', bio.tanggal_lahir) AS `tgl_lahir`,
            IF(bio.tanggal_resign IS NULL OR bio.tanggal_resign = '0000-00-00', '', bio.tanggal_resign) AS `tgl_resign`,
            IF(bio.tanggal_bergabung IS NULL OR bio.tanggal_bergabung = '0000-00-00', '', bio.tanggal_bergabung) AS `tgl_bergabung`,
            COALESCE(NULLIF(TRIM((
                SELECT d.alias FROM {$hr_trn}trn_struktur_organisasi so
                JOIN {$hr_mst}mst_struktur_organisasi_detail d ON d.id = so.id_so_detail
                WHERE so.nik = bio.nik AND d.id_trn_posisi = tp.id
                AND so.start_date <= CURDATE() AND (so.end_date IS NULL OR so.end_date > CURDATE())
                ORDER BY so.start_date DESC, so.id DESC LIMIT 1
            )), ''), mp.nama) AS `nama_jabatan`,
            td.kode_lokasi AS `kode_lokasi`,
            lok.nama AS `nama_lokasi`,
            rtj.kode_tingkat_jabatan,
            1 AS is_team
            FROM {$hr_mst}mst_biodata bio
            LEFT JOIN {$hr_trn}trn_riwayat_posisi rp ON rp.id = (
                SELECT x.id FROM {$hr_trn}trn_riwayat_posisi x
                WHERE x.nik = bio.nik
                AND (x.tanggal_akhir IS NULL OR x.tanggal_akhir = '0000-00-00' OR x.tanggal_akhir >= NOW())
                ORDER BY x.tanggal_awal DESC, x.id DESC LIMIT 1
            )
            LEFT JOIN {$hr_trn}trn_posisi tp ON tp.id = rp.id_posisi
            LEFT JOIN {$hr_mst}mst_posisi mp ON mp.kode = tp.kode_posisi
            LEFT JOIN {$hr_trn}trn_department td ON td.id = tp.id_trn_department
            LEFT JOIN {$hr_mst}mst_lokasi lok ON lok.kode = td.kode_lokasi
            LEFT JOIN {$hr_trn}trn_riwayat_tingkat_jabatan rtj ON rtj.id = (
                SELECT y.id FROM {$hr_trn}trn_riwayat_tingkat_jabatan y
                WHERE y.nik = bio.nik
                AND (y.tanggal_akhir IS NULL OR y.tanggal_akhir = '0000-00-00' OR y.tanggal_akhir >= NOW())
                ORDER BY y.tanggal_awal DESC, y.id DESC LIMIT 1
            )
            WHERE (bio.tanggal_resign IS NULL OR bio.tanggal_resign = '0000-00-00' OR bio.tanggal_resign >= CURDATE()) AND bio.nik = ? LIMIT 1";

        $data = DB::select($query, [$nik]);
        foreach ($data as $key => $value) {
            $has_photo = $this->file_exists_check($value->nik, 'employee_photo');
            $data[$key]->has_photo = $has_photo ? true : false;
            $data[$key]->photo_url = $has_photo;
            $data[$key] = new EmployeeResource($value);
        }

        $data = $data[0] ?? null;
        $res["data"] = collect($data)->toArray();
        $this->jsonTrue($res);
    }
}
