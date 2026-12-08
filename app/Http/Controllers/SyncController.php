<?php

namespace App\Http\Controllers;

use App\Http\Controllers\BaseController as BaseController;
use App\Http\Requests\GetSyncDataSizeRequest;
use App\Http\Requests\SyncAssessmentRequest;
use App\Http\Requests\SyncEmployeePhotoRequest;
use App\Http\Requests\SyncEmployeeRequest;
use App\Http\Requests\SyncInspectionPhotoRequest;
use App\Http\Requests\SyncInspectionRequest;
use App\Http\Requests\SyncKnowledgeRequest;
use App\Http\Requests\SyncPhotoRequest;
use App\Http\Requests\SyncTalentDevelopmentRequest;
use App\Http\Requests\SyncTransactionRequest;
use App\Http\Resources\EmployeeResource;
use App\Http\Resources\KnowledgeDetailResource;
use App\Models\BiodataModel;
use App\Models\PaPointModel;
use App\Models\Roles00EmployeeModel;
use App\Models\Roles00IDPModel;
use App\Models\Roles00TdModel;
use App\Models\TrnEducationModel;
use App\Models\TrnIDPModel;
use App\Models\TrnInspection01Model;
use App\Models\TrnInspection02Model;
use App\Models\TrnJobExperienceModel;
use App\Models\TrnKnowledge01Model;
use App\Models\TrnKnowledge02Model;
use App\Models\TrnKnowledge03Model;
use App\Models\TrnNotes01Model;
use App\Models\TrnPDRModel;
use App\Models\TrnTalentDevelopmentModel;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

class SyncController extends BaseController
{
	protected $uc;
	protected $base;

	public function __construct()
	{
		$this->uc = new UploadController();
		$this->base = new BaseController();
	}

	private function storageData($emp, $dir, $field, $size_only = false, $check_exist = false)
	{
		$data = [];
		$total_photo = 0;
		if (count($emp) > 0) {
			foreach ($emp as $key => $value) {
				$dt = [];
				$path = $this->file_exists_check($value->$field, $dir);
				if ($size_only) {
					if ($path) $total_photo += File::size($path);
				} else if ($check_exist) {
					array_push($data, $path ? true : false);
				} else {
					$dt['nik'] = $value->nik;
					if ($path) $dt['photo'] = base64_encode(file_get_contents($path));
				}
				array_push($data, $dt);
			}
		}
		return $size_only ? $total_photo : $data;
	}

	// informance's SyncController::base64Image($id, $path); renamed because BaseController::base64Image($path) has another signature
	private function base64ImageWithId($id, $path)
	{
		$base64Image = '';
		(bool)$validBase64 = base64_encode(base64_decode($path, true)) === $path;
		if (strpos($id, 'OLD') !== FALSE && $validBase64) {
			$base64Image = $path;
		} else {
			if (file_exists($path)) {
				$base64Image = base64_encode(file_get_contents($path));
			}
		}
		return $base64Image;
	}

	public function getByteSize($data)
	{
		return mb_strlen(json_encode($data, JSON_NUMERIC_CHECK), $this->base->encoding);
	}

	private function getPaPointData($nik, array $ids)
	{
		$user_nik = $this->getNik(request()->bearerToken());

		$roles = Roles00EmployeeModel::where('nik', $user_nik)->first();

		if ($roles) {
			$data = PaPointModel::get()->map(function ($item) {
				return [
					"id" => (string)$item->id,
					"nik" => (string)$item->nik,
					"year" => (string)$item->year,
					"performance" => (string)$item->performance,
				];
			})->sortBy([
				["nik", "asc"],
				["year", "desc"]
			])->values();
		} else {

			$nik_all = [];
			foreach ($nik as $n) {
				$nik_all[] = $n->resource->nik;
			}

			$data = PaPointModel::whereIn('nik', $nik_all)->whereNotIn('id', $ids)->get()->map(function ($item) {
				return [
					"id" => (string)$item->id,
					"nik" => (string)$item->nik,
					"year" => (string)$item->year,
					"performance" => (string)$item->performance,
				];
			})->sortBy([
				["nik", "asc"],
				["year", "desc"]
			])->values();
		}

		return $data;
	}

	private function get_niks_from_idp($nik): array
	{
		$niks_from_idp = [];

		//// add new nik from idp into $niks
		//// prupose: to get the job history who not in user employee from idp data
		#1 get data id_job_history_staff from idp
		$roles_00 = Roles00IDPModel::where('nik', $nik)->first();

		if ($roles_00) {
			// jobLeader / jobStaff / jobPic (informance) do not exist on the model; leader / staff / pic replace them
			$nik_staff_leader = TrnIDPModel::with([
				'leader',
				'staff',
				'idpTargets' => function ($query) {
					$query->with('kompetensi');
					$query->with('pic');
					$query->with('developmentType');
					$query->with(['idpActuals' => function ($query) {
						$query->with([
							'idpActualReviews' => function ($query) {
								$query->orderBy('created_at', 'DESC');
							}
						]);
					}]);
				},
			])
				->where('tgl_mulai', '<=', date('Y-m-d'))
				->where('tgl_selesai', '>=', date('Y-m-d'))
				->get()->toArray();
		} else {

			## start edit
			$nik_staff_leader = TrnIDPModel::with('idpTargets:idp_id,nik_pic')
				->where(function ($query) use ($nik) {
					$query->where('nik_leader', $nik)
						->orWhere('nik_staff', $nik)
						->orWhereHas('idpTargets', function ($query) use ($nik) {
							$query->where('nik_pic', $nik);
						});
				})
				->get()
				->toArray();
		}

		$combinedArray = [];
		if (count($nik_staff_leader)) {
			// Iterate through the result set and combine values into a single array
			foreach ($nik_staff_leader as $record) {
				$combinedArray[] = $record['nik_staff'];
				$combinedArray[] = $record['nik_leader'];

				if (count($record['idp_targets']) > 0) {
					$targets = $record['idp_targets'];
					$nik_pic = array_column($targets, 'nik_pic');
					$nik_pic = array_unique($nik_pic);
					$nik_pic = array_values($nik_pic);
					if (count($nik_pic) > 0) {
						foreach ($nik_pic as $pic) {
							$combinedArray[] = $pic;
						}
					}
				}
			}
			// Remove duplicate values
			$uniqueArray = array_unique($combinedArray);
			// Convert the unique array to indexed array
			$uniqueArray = array_values($uniqueArray);

			// getDataNew() needs plain nik strings for its IN (...) clause
			$niks_from_idp = BiodataModel::whereIn('nik', $uniqueArray)->pluck('nik')->toArray();
		}

		## stop here

		return $niks_from_idp;
	}

	private function get_niks_from_td($nik): array
	{
		$niks_from_td = [];

		//// add new nik from idp into $niks
		//// prupose: to get the job history who not in user employee from idp data
		#1 get data id_job_history_staff from idp
		$roles_00 = Roles00TdModel::where('nik', $nik)->first();

		// informance filtered on tgl_selesai, but that column does not exist in trn_talent_development
		if ($roles_00) {
			$nik_leader = TrnTalentDevelopmentModel::get()->toArray();
		} else {
			$nik_leader = TrnTalentDevelopmentModel::where(function ($query) use ($nik) {
				$query->where('nik_leader', $nik)
					->orWhere('nik_staff', $nik);
			})
				->get()
				->toArray();
		}

		$combinedArray = [];
		if (count($nik_leader)) {
			// Iterate through the result set and combine values into a single array
			foreach ($nik_leader as $record) {
				$combinedArray[] = $record['nik_leader'];
				$combinedArray[] = $record['nik_staff'];
			}
			// Remove duplicate values
			$uniqueArray = array_unique($combinedArray);
			// Convert the unique array to indexed array
			$uniqueArray = array_values($uniqueArray);

			// getDataNew() needs plain nik strings for its IN (...) clause
			$niks_from_td = BiodataModel::whereIn('nik', $uniqueArray)->pluck('nik')->toArray();
		}

		return $niks_from_td;
	}

	public function getDataNew($request, $input, $module, $last_sync = '')
	{
		// 01 get user from token
		$token = $request->bearerToken();
		$nik = $this->getNik($token);

		$allowed_module = ['employees', 'employees_and_others', 'get_team'];
		if (!in_array($module, $allowed_module)) return [];

		$niks = isset($input['niks']) ? $input['niks'] : [];

		$roles = Roles00EmployeeModel::where('nik', $nik)->first();

		$hr_mst = resolve('db_prefix') . resolve('db_hr_master');
		$hr_trn = resolve('db_prefix') . resolve('db_hr_transaksi');

		if ($roles) {
			$data = DB::select("
                SELECT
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
                rp.id AS id_riwayat_posisi,
                rtj.id AS id_riwayat_tingkat_jabatan,
                rtk.id AS id_riwayat_tipe_karyawan,
                rtk.kode_tipe_karyawan,
                rdp.id AS id_riwayat_detail_perusahaan,
                rdp.id_detail_perusahaan,
                1 as is_team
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
                LEFT JOIN {$hr_trn}trn_riwayat_tipe_karyawan rtk ON rtk.id = (
                    SELECT z.id FROM {$hr_trn}trn_riwayat_tipe_karyawan z
                    WHERE z.nik = bio.nik
                    AND (z.tanggal_akhir IS NULL OR z.tanggal_akhir = '0000-00-00' OR z.tanggal_akhir >= NOW())
                    ORDER BY z.tanggal_awal DESC, z.id DESC LIMIT 1
                )
                LEFT JOIN {$hr_trn}trn_riwayat_detail_perusahaan rdp ON rdp.id = (
                    SELECT w.id FROM {$hr_trn}trn_riwayat_detail_perusahaan w
                    WHERE w.nik = bio.nik
                    AND (w.tanggal_akhir IS NULL OR w.tanggal_akhir = '0000-00-00' OR w.tanggal_akhir >= NOW())
                    ORDER BY w.tanggal_awal DESC, w.id DESC LIMIT 1
                )
                WHERE (bio.tanggal_resign IS NULL OR bio.tanggal_resign = '0000-00-00') AND bio.nik NOT IN  ('1', '100')
                ORDER BY nama"
			);
		} else {
			$niks_from_idp = $this->get_niks_from_idp($nik);
			$niks_from_td = $this->get_niks_from_td($nik);

			$include = array_unique(array_merge($niks_from_idp, $niks_from_td));
			// $include = array_unique(array_merge([$nik]));
			$in = "";
			$ex = "";

			if (count($niks) > 0) {
				foreach ($niks as $index => $i) {
					if ($index == 0) {
						$ex = $ex . "'" . $i . "'";
					} else {
						$ex = $ex . ",'" . $i . "'";
					}
				}
			} else {
				$ex = "";
			}

			// Query untuk mengambil tim diluar dari exclude
			// (no GROUP BY / ORDER BY at the end so the NOT IN exclusion below can be appended to the WHERE)
			$query = "WITH RECURSIVE team_hierarchy AS (

                SELECT *, 0 AS `is_team`
                FROM {$hr_mst}mst_biodata
                WHERE nik IN ('" . $nik . "')

                UNION ALL

                SELECT b.*, 1 AS `is_team`
                FROM {$hr_mst}mst_biodata b
                INNER JOIN team_hierarchy th ON b.nik_superior_01 = th.nik OR b.nik_superior_02 = th.nik

            )
            SELECT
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
            rp.id AS id_riwayat_posisi,
            rtj.id AS id_riwayat_tingkat_jabatan,
            rtk.id AS id_riwayat_tipe_karyawan,
            rtk.kode_tipe_karyawan,
            rdp.id AS id_riwayat_detail_perusahaan,
            rdp.id_detail_perusahaan,
            bio.is_team
            FROM team_hierarchy bio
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
            LEFT JOIN {$hr_trn}trn_riwayat_tipe_karyawan rtk ON rtk.id = (
                SELECT z.id FROM {$hr_trn}trn_riwayat_tipe_karyawan z
                WHERE z.nik = bio.nik
                AND (z.tanggal_akhir IS NULL OR z.tanggal_akhir = '0000-00-00' OR z.tanggal_akhir >= NOW())
                ORDER BY z.tanggal_awal DESC, z.id DESC LIMIT 1
            )
            LEFT JOIN {$hr_trn}trn_riwayat_detail_perusahaan rdp ON rdp.id = (
                SELECT w.id FROM {$hr_trn}trn_riwayat_detail_perusahaan w
                WHERE w.nik = bio.nik
                AND (w.tanggal_akhir IS NULL OR w.tanggal_akhir = '0000-00-00' OR w.tanggal_akhir >= NOW())
                ORDER BY w.tanggal_awal DESC, w.id DESC LIMIT 1
            )
            WHERE (bio.tanggal_resign IS NULL OR bio.tanggal_resign = '0000-00-00')";

			if ($ex != "") {
				$query .= " AND bio.nik NOT IN ($ex)";
			}

			$data = DB::select($query);

			$nik_get = collect($data)->pluck('nik')->toArray();

			$include = array_values(array_diff($include, $nik_get));

			if (count($include) > 0) {
				foreach ($include as $index => $i) {
					if ($index == 0) {
						$in = $in . "'" . $i . "'";
					} else {
						$in = $in . ",'" . $i . "'";
					}
				}
			} else {
				$in = "''";
			}

			$data_idp_td = [];
			if ($module != "get_team") {
				// Query untuk yang idp dan td diluar dari tim dan exclude
				// (no ORDER BY / GROUP BY at the end so the NOT IN exclusion below can be appended to the WHERE)
				$query_2 = "SELECT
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
                    rp.id AS id_riwayat_posisi,
                    rtj.id AS id_riwayat_tingkat_jabatan,
                    rtk.id AS id_riwayat_tipe_karyawan,
                    rtk.kode_tipe_karyawan,
                    rdp.id AS id_riwayat_detail_perusahaan,
                    rdp.id_detail_perusahaan,
                    0 AS is_team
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
                    LEFT JOIN {$hr_trn}trn_riwayat_tipe_karyawan rtk ON rtk.id = (
                        SELECT z.id FROM {$hr_trn}trn_riwayat_tipe_karyawan z
                        WHERE z.nik = bio.nik
                        AND (z.tanggal_akhir IS NULL OR z.tanggal_akhir = '0000-00-00' OR z.tanggal_akhir >= NOW())
                        ORDER BY z.tanggal_awal DESC, z.id DESC LIMIT 1
                    )
                    LEFT JOIN {$hr_trn}trn_riwayat_detail_perusahaan rdp ON rdp.id = (
                        SELECT w.id FROM {$hr_trn}trn_riwayat_detail_perusahaan w
                        WHERE w.nik = bio.nik
                        AND (w.tanggal_akhir IS NULL OR w.tanggal_akhir = '0000-00-00' OR w.tanggal_akhir >= NOW())
                        ORDER BY w.tanggal_awal DESC, w.id DESC LIMIT 1
                    )
                    WHERE (bio.tanggal_resign IS NULL OR bio.tanggal_resign = '0000-00-00') AND bio.nik IN (" . $in . ")";

				if ($ex != "") {
					$query_2 .= " AND bio.nik NOT IN ($ex)";
				}

				$data_idp_td = DB::select($query_2);
			}

			$data = array_merge($data, $data_idp_td);

			$data = $this->sort_the_array_object($data, 'nama', SORT_ASC);
		}

		foreach ($data as $key => $value) {
			$has_photo = $this->file_exists_check($value->nik, 'employee_photo');
			$data[$key]->has_photo = $has_photo ? true : false;
			$data[$key]->photo_url = $has_photo;
			$data[$key] = new EmployeeResource($value);
		}

		return $data;
	}

	/**
	 * Job history timeline. [$only_nik]: one person only (Face Card online, access checked by the caller).
	 */
	private function getJobHistoryData($only_nik = null)
	{
		$user_nik = $this->getNik(request()->bearerToken());

		$roles = Roles00EmployeeModel::where('nik', $user_nik)->first();

		$hr_mst = resolve('db_prefix') . resolve('db_hr_master');
		$hr_trn = resolve('db_prefix') . resolve('db_hr_transaksi');

		if ($roles || $only_nik) {
			$only = $only_nik ? " WHERE nik = ?" : "";
			$data = DB::select("WITH
            rp_n  AS (SELECT nik, tanggal_awal, ROW_NUMBER() OVER (PARTITION BY nik ORDER BY tanggal_awal, id) AS rn FROM {$hr_trn}trn_riwayat_posisi{$only}),
            rtj_n AS (SELECT nik, tanggal_awal, ROW_NUMBER() OVER (PARTITION BY nik ORDER BY tanggal_awal, id) AS rn FROM {$hr_trn}trn_riwayat_tingkat_jabatan{$only}),
            rtk_n AS (SELECT nik, tanggal_awal, ROW_NUMBER() OVER (PARTITION BY nik ORDER BY tanggal_awal, id) AS rn FROM {$hr_trn}trn_riwayat_tipe_karyawan{$only}),
            rdp_n AS (SELECT nik, tanggal_awal, ROW_NUMBER() OVER (PARTITION BY nik ORDER BY tanggal_awal, id) AS rn FROM {$hr_trn}trn_riwayat_detail_perusahaan{$only}),
            first_dates AS (
                SELECT nik, MIN(tanggal_awal) AS tanggal_awal FROM (
                    SELECT nik, tanggal_awal FROM rp_n WHERE rn = 1
                    UNION ALL SELECT nik, tanggal_awal FROM rtj_n WHERE rn = 1
                    UNION ALL SELECT nik, tanggal_awal FROM rtk_n WHERE rn = 1
                    UNION ALL SELECT nik, tanggal_awal FROM rdp_n WHERE rn = 1
                ) f GROUP BY nik
            ),
            all_dates AS (
                SELECT nik, tanggal_awal FROM first_dates
                UNION SELECT nik, tanggal_awal FROM rp_n WHERE rn > 1
                UNION SELECT nik, tanggal_awal FROM rtj_n WHERE rn > 1
                UNION SELECT nik, tanggal_awal FROM rtk_n WHERE rn > 1
                UNION SELECT nik, tanggal_awal FROM rdp_n WHERE rn > 1
            ),
            timeline AS (
                SELECT nik, tanggal_awal,
                LEAD(tanggal_awal) OVER (PARTITION BY nik ORDER BY tanggal_awal) AS next_awal
                FROM all_dates
            )
            SELECT
            bio.nik,
            bio.nama AS `nama`,
            rp.id AS id_riwayat_posisi,
            rtj.id AS id_riwayat_tingkat_jabatan,
            rtj.kode_tingkat_jabatan,
            rtk.id AS id_riwayat_tipe_karyawan,
            rtk.kode_tipe_karyawan,
            rdp.id AS id_riwayat_detail_perusahaan,
            rdp.id_detail_perusahaan,
            tl.tanggal_awal AS tgl_awal,
            DATE_SUB(tl.next_awal, INTERVAL 1 DAY) AS tgl_akhir
            FROM {$hr_mst}mst_biodata bio
            INNER JOIN timeline tl ON tl.nik = bio.nik
            LEFT JOIN {$hr_trn}trn_riwayat_posisi rp ON rp.id = COALESCE(
                (SELECT x.id FROM {$hr_trn}trn_riwayat_posisi x WHERE x.nik = tl.nik AND x.tanggal_awal <= tl.tanggal_awal ORDER BY x.tanggal_awal DESC, x.id DESC LIMIT 1),                 (SELECT x.id FROM {$hr_trn}trn_riwayat_posisi x WHERE x.nik = tl.nik ORDER BY x.tanggal_awal, x.id LIMIT 1)
            )
            LEFT JOIN {$hr_trn}trn_riwayat_tingkat_jabatan rtj ON rtj.id = COALESCE(
                (SELECT x.id FROM {$hr_trn}trn_riwayat_tingkat_jabatan x WHERE x.nik = tl.nik AND x.tanggal_awal <= tl.tanggal_awal ORDER BY x.tanggal_awal DESC, x.id DESC LIMIT 1),                 (SELECT x.id FROM {$hr_trn}trn_riwayat_tingkat_jabatan x WHERE x.nik = tl.nik ORDER BY x.tanggal_awal, x.id LIMIT 1)
            )
            LEFT JOIN {$hr_trn}trn_riwayat_tipe_karyawan rtk ON rtk.id = COALESCE(
                (SELECT x.id FROM {$hr_trn}trn_riwayat_tipe_karyawan x WHERE x.nik = tl.nik AND x.tanggal_awal <= tl.tanggal_awal ORDER BY x.tanggal_awal DESC, x.id DESC LIMIT 1),                 (SELECT x.id FROM {$hr_trn}trn_riwayat_tipe_karyawan x WHERE x.nik = tl.nik ORDER BY x.tanggal_awal, x.id LIMIT 1)
            )
            LEFT JOIN {$hr_trn}trn_riwayat_detail_perusahaan rdp ON rdp.id = COALESCE(
                (SELECT w.id FROM {$hr_trn}trn_riwayat_detail_perusahaan w WHERE w.nik = tl.nik AND w.tanggal_awal <= tl.tanggal_awal ORDER BY w.tanggal_awal DESC, w.id DESC LIMIT 1),                 (SELECT w.id FROM {$hr_trn}trn_riwayat_detail_perusahaan w WHERE w.nik = tl.nik ORDER BY w.tanggal_awal, w.id LIMIT 1)
            )
            WHERE (bio.tanggal_resign IS NULL OR bio.tanggal_resign = '0000-00-00')" . ($only_nik ? " AND bio.nik = ?" : "") . "
            ORDER BY bio.nik, tl.tanggal_awal", $only_nik ? array_fill(0, 5, $only_nik) : []);
		} else {
			$data = DB::select("WITH RECURSIVE team_hierarchy AS (
            SELECT *, 0 AS `is_team`
            FROM {$hr_mst}mst_biodata
            WHERE nik IN ('" . $user_nik . "')

            UNION ALL

            SELECT b.*, 1 AS `is_team`
            FROM {$hr_mst}mst_biodata b
            INNER JOIN team_hierarchy th ON b.nik_superior_01 = th.nik OR b.nik_superior_02 = th.nik
            ),
            rp_n AS (SELECT nik, tanggal_awal, ROW_NUMBER() OVER (PARTITION BY nik ORDER BY tanggal_awal, id) AS rn FROM {$hr_trn}trn_riwayat_posisi WHERE nik IN (SELECT nik FROM team_hierarchy)),
            rtj_n AS (SELECT nik, tanggal_awal, ROW_NUMBER() OVER (PARTITION BY nik ORDER BY tanggal_awal, id) AS rn FROM {$hr_trn}trn_riwayat_tingkat_jabatan WHERE nik IN (SELECT nik FROM team_hierarchy)),
            rtk_n AS (SELECT nik, tanggal_awal, ROW_NUMBER() OVER (PARTITION BY nik ORDER BY tanggal_awal, id) AS rn FROM {$hr_trn}trn_riwayat_tipe_karyawan WHERE nik IN (SELECT nik FROM team_hierarchy)),
            rdp_n AS (SELECT nik, tanggal_awal, ROW_NUMBER() OVER (PARTITION BY nik ORDER BY tanggal_awal, id) AS rn FROM {$hr_trn}trn_riwayat_detail_perusahaan WHERE nik IN (SELECT nik FROM team_hierarchy)),
            first_dates AS (
                SELECT nik, MIN(tanggal_awal) AS tanggal_awal FROM (
                    SELECT nik, tanggal_awal FROM rp_n WHERE rn = 1
                    UNION ALL SELECT nik, tanggal_awal FROM rtj_n WHERE rn = 1
                    UNION ALL SELECT nik, tanggal_awal FROM rtk_n WHERE rn = 1
                    UNION ALL SELECT nik, tanggal_awal FROM rdp_n WHERE rn = 1
                ) f GROUP BY nik
            ),
            all_dates AS (
                SELECT nik, tanggal_awal FROM first_dates
                UNION SELECT nik, tanggal_awal FROM rp_n WHERE rn > 1
                UNION SELECT nik, tanggal_awal FROM rtj_n WHERE rn > 1
                UNION SELECT nik, tanggal_awal FROM rtk_n WHERE rn > 1
                UNION SELECT nik, tanggal_awal FROM rdp_n WHERE rn > 1
            ),
            timeline AS (
                SELECT nik, tanggal_awal,
                LEAD(tanggal_awal) OVER (PARTITION BY nik ORDER BY tanggal_awal) AS next_awal
                FROM all_dates
            )
            SELECT
            bio.nik,
            bio.nama AS `nama`,
            rp.id AS id_riwayat_posisi,
            rtj.id AS id_riwayat_tingkat_jabatan,
            rtj.kode_tingkat_jabatan,
            rtk.id AS id_riwayat_tipe_karyawan,
            rtk.kode_tipe_karyawan,
            rdp.id AS id_riwayat_detail_perusahaan,
            rdp.id_detail_perusahaan,
            tl.tanggal_awal AS tgl_awal,
            DATE_SUB(tl.next_awal, INTERVAL 1 DAY) AS tgl_akhir
            FROM team_hierarchy bio
            INNER JOIN timeline tl ON tl.nik = bio.nik
            LEFT JOIN {$hr_trn}trn_riwayat_posisi rp ON rp.id = COALESCE(
                (SELECT x.id FROM {$hr_trn}trn_riwayat_posisi x WHERE x.nik = tl.nik AND x.tanggal_awal <= tl.tanggal_awal ORDER BY x.tanggal_awal DESC, x.id DESC LIMIT 1),                 (SELECT x.id FROM {$hr_trn}trn_riwayat_posisi x WHERE x.nik = tl.nik ORDER BY x.tanggal_awal, x.id LIMIT 1)
            )
            LEFT JOIN {$hr_trn}trn_riwayat_tingkat_jabatan rtj ON rtj.id = COALESCE(
                (SELECT x.id FROM {$hr_trn}trn_riwayat_tingkat_jabatan x WHERE x.nik = tl.nik AND x.tanggal_awal <= tl.tanggal_awal ORDER BY x.tanggal_awal DESC, x.id DESC LIMIT 1),                 (SELECT x.id FROM {$hr_trn}trn_riwayat_tingkat_jabatan x WHERE x.nik = tl.nik ORDER BY x.tanggal_awal, x.id LIMIT 1)
            )
            LEFT JOIN {$hr_trn}trn_riwayat_tipe_karyawan rtk ON rtk.id = COALESCE(
                (SELECT x.id FROM {$hr_trn}trn_riwayat_tipe_karyawan x WHERE x.nik = tl.nik AND x.tanggal_awal <= tl.tanggal_awal ORDER BY x.tanggal_awal DESC, x.id DESC LIMIT 1),                 (SELECT x.id FROM {$hr_trn}trn_riwayat_tipe_karyawan x WHERE x.nik = tl.nik ORDER BY x.tanggal_awal, x.id LIMIT 1)
            )
            LEFT JOIN {$hr_trn}trn_riwayat_detail_perusahaan rdp ON rdp.id = COALESCE(
                (SELECT w.id FROM {$hr_trn}trn_riwayat_detail_perusahaan w WHERE w.nik = tl.nik AND w.tanggal_awal <= tl.tanggal_awal ORDER BY w.tanggal_awal DESC, w.id DESC LIMIT 1),                 (SELECT w.id FROM {$hr_trn}trn_riwayat_detail_perusahaan w WHERE w.nik = tl.nik ORDER BY w.tanggal_awal, w.id LIMIT 1)
            )
            WHERE (bio.tanggal_resign IS NULL OR bio.tanggal_resign = '0000-00-00')
            ORDER BY bio.nik, tl.tanggal_awal");
		}

		return $data;
	}

	private function getEducationData($roles, $nik, array $ids)
	{
		if ($roles) {
			$data = TrnEducationModel::with(['institusi', 'jurusan'])->get()->map(function ($item) {
				return [
					"id" => (string)$item->id,
					"nik" => (string)$item->nik,
					"nama_pendidikan" => (string)$item->tingkat_pendidikan,
					"nama_jurusan" => (string)($item->jurusan->nama ?? ""),
					"nama_institusi" => (string)($item->institusi->nama ?? ""),
					"tahun_awal" => (string)$item->tahun_mulai,
					"tahun_akhir" => (string)$item->tahun_akhir,
				];
			});
		} else {
			$nik_all = [];
			foreach ($nik as $n) {
				$nik_all[] = $n->resource->nik;
			}

			$data = TrnEducationModel::with(['institusi', 'jurusan'])->whereIn('nik', $nik_all)->whereNotIn('id', $ids)->get()->map(function ($item) {
				return [
					"id" => (string)$item->id,
					"nik" => (string)$item->nik,
					"nama_pendidikan" => (string)$item->tingkat_pendidikan,
					"nama_jurusan" => (string)($item->jurusan->nama ?? ""),
					"nama_institusi" => (string)($item->institusi->nama ?? ""),
					"tahun_awal" => (string)$item->tahun_mulai,
					"tahun_akhir" => (string)$item->tahun_akhir,
				];
			});
		}

		return $data;
	}

	private function getJobExperienceData($roles, $nik, array $ids)
	{
		$data = [];

		if ($roles) {
			$data = TrnJobExperienceModel::get()->map(function ($item) {
				return [
					"id" => (string)$item->id,
					"nik" => (string)$item->nik,
					"nama_jabatan" => (string)$item->nama_jabatan,
					"nama_perusahaan" => (string)$item->nama_perusahaan,
					"tahun_awal" => (string)Carbon::parse($item->tanggal_awal)->year,
					"tahun_akhir" => (string)Carbon::parse($item->tanggal_akhir)->year
				];
			});
		} else {
			$nik_all = [];
			foreach ($nik as $n) {
				$nik_all[] = $n->resource->nik;
			}

			$data = TrnJobExperienceModel::whereIn('nik', $nik_all)->whereNotIn('id', $ids)->get()->map(function ($item) {
				return [
					"id" => (string)$item->id,
					"nik" => (string)$item->nik,
					"nama_jabatan" => (string)$item->nama_jabatan,
					"nama_perusahaan" => (string)$item->nama_perusahaan,
					"tahun_awal" => (string)Carbon::parse($item->tanggal_awal)->year,
					"tahun_akhir" => (string)Carbon::parse($item->tanggal_akhir)->year
				];
			});
		}

		return $data;
	}

	public function getSyncDataSize_new(GetSyncDataSizeRequest $request)
	{
		$input = $request->validated();
		$token = $request->bearerToken();
		$user_nik = $this->getNik($token);

		$Knowledge01 = new TrnKnowledge01Model();
		$Knowledge02 = new TrnKnowledge02Model();
		$Knowledge03 = new TrnKnowledge03Model();

		$knowledge_photo = 0;

		// get knowledge
		$id_knowledge = isset($input['id_knowledge']) ? $input['id_knowledge'] : false;
		$knowledge = $Knowledge01->getDataSync($id_knowledge);
		if (count($knowledge) > 0) {
			foreach ($knowledge as $key => $value) {
				$knowledge[$key]->detail_like_view = $Knowledge03->getData($value->id);
				$knowledge[$key]->image = '';
				$images = $Knowledge02->getData($value->id);
				if (count($images) > 0) {
					foreach ($images as $v) {
						$base64Photo = $this->base64ImageWithId($v->knowledge_id_01, $v->file_path);
						if ($base64Photo) $knowledge_photo += strlen(base64_decode($base64Photo));
					}
				}
			}
		}

		// 01 get employee data
		$param_emp = $input;
		$param_emp['niks'] = isset($input['id_employee']) ? $input['id_employee'] : [];
		$employees = $this->getDataNew($request, $param_emp, 'employees_and_others');

		$roles = Roles00EmployeeModel::where('nik', $user_nik)->first();

		// 02 get employee photo
		$employees_photo = $this->storageData($employees, 'employee_photo', 'nik', true);

		// 03 get employee job history (id_job_history is not used as a filter, same as informance)
		$job_history = $this->getJobHistoryData();

		$nik = $this->getDataNew($request, $input, 'get_team');

		// 04 get education
		$id_education = isset($input['id_education']) ? $input['id_education'] : [];
		$education = $this->getEducationData($roles, (isset($roles) ? [] : $nik), $id_education);

		// 05 get experience
		$id_experience = isset($input['id_experience']) ? $input['id_experience'] : [];
		$experience = $this->getJobExperienceData($roles, (isset($roles) ? [] : $nik), $id_experience);

		$nik_all = [];
		foreach ($nik as $n) {
			$nik_all[] = $n->resource->nik;
		}
		// 06 PDR
		$pdr = TrnPDRModel::whereIn('nik_staff', $nik_all)->whereNotIn('id', $input["id_pdr"])->get();

		// 07 Assessment
		$assessment = BiodataModel::with([
			'assessments.details.group',
			'assessments.details.detail'
		])->whereHas('assessments')->whereIn('nik', $nik_all)
			->get()
			->flatMap(function ($bio) {
				return $bio->assessments->map(function ($item) {
					return [
						"id" => (string)$item->id,
						"tahun" => $item->year,
						"nik" => $item->nik,
						"nama" => $item->nama,
						"summary" => $item->summary,
						"details" => $item->details->map(function ($d) {
							return [
								"id" => (string)$d->id,
								"id_trn_assessment" => (string)$d->id_trn_assessment,
								"kode_assessment_group" => $d->kode_assessment_group,
								"nama_assessment_group" => $d->group->nama ?? null,
								"kode_assessment_detail" => $d->kode_assessment_detail,
								"nama_assessment_detail" => $d->detail->nama ?? null,
							];
						})->values(),
					];
				});
			})
			->values();

		// 09 get IDP and photo
		$idp_actual_controller = new IDPActualController();
		$idp_actual_ids = [];
		$idp = $idp_actual_controller->get_data_sync_idp_new($request, $input['id_idp'], isset($input["id_idp_target"]) ? $input["id_idp_target"] : [], isset($input["id_idp_actual"]) ? $input["id_idp_actual"] : [], isset($input["id_idp_actual_review"]) ? $input["id_idp_actual_review"] : []);

		foreach ($idp as $header) {
			foreach ($header->resource->idpTargets as $targets) {
				if (count($targets->idpActuals) == 0) {
					continue;
				}
				$idp_actual_ids[] = $targets->idpActuals->pluck('id')->toArray();
			}
		}

		if (isset($input["id_idp_actual_image"]) && count($input["id_idp_actual_image"]) > 0) {
			$idp_actual_ids[] = $input["id_idp_actual_image"];
		}

		$idp_actual_ids = Arr::flatten($idp_actual_ids);
		$idp_actual_images = $idp_actual_controller->storageData($idp_actual_ids);


		// 10 get Talent Development
		$td_controller = new TalentDevelopmentActualController();
		$td = [];
		$td_actual_ids = [];
		if (isset($input["id_talent_development"])) {
			$td = $td_controller->get_data_sync_td_new($request, $input['id_talent_development'], isset($input["id_talent_development_target"]) ? $input["id_talent_development_target"] : [], isset($input["id_talent_development_actual"]) ? $input["id_talent_development_actual"] : [], isset($input["id_talent_development_actual_review"]) ? $input["id_talent_development_actual_review"] : [], isset($input["id_penilaian"]) ? $input["id_penilaian"] : []);
			foreach ($td as $header) {
				foreach ($header->resource->tdTargets as $targets) {
					if (count($targets->tdActuals) == 0) {
						continue;
					}
					$td_actual_ids[] = $targets->tdActuals->pluck('id')->toArray();
				}
			}
		}

		if (isset($input["id_talent_development_actual_image"]) && count($input["id_talent_development_actual_image"]) > 0) {
			$td_actual_ids[] = $input["id_talent_development_actual_image"];
		}

		$td_actual_ids = Arr::flatten($td_actual_ids);

		$td_actual_images = $td_controller->storageData($td_actual_ids);

		// PA Point
		$id_pa_point = isset($input['id_pa_point']) ? $input['id_pa_point'] : [];
		$pa_point = $this->getPaPointData($nik, $id_pa_point);

		$res['data'] = [
			'employee' => $this->getByteSize($employees),
			'employee_photo' => $employees_photo,
			'education' => $this->getByteSize($education),
			'job_history' => $this->getByteSize($job_history),
			'experience' => $this->getByteSize($experience),
			'pdr' => $this->getByteSize($pdr),
			'assessment' => $this->getByteSize($assessment),
			'knowledge' => $this->getByteSize($knowledge) + $knowledge_photo,
			'idp' => $this->getByteSize($idp),
			'idp_images_count' => isset($idp_actual_images) ? $idp_actual_images : 0,
			'talent_development' => isset($td) ? $this->getByteSize($td) : 0,
			'talent_development_images_count' => isset($td_actual_images) ? $td_actual_images : 0,
			'pa_point' => $this->getByteSize($pa_point)
		];

		$res['message'] = __('domain.success_get_sync_data_size_all_format_is_in_byte_please_convert_to_kb_or_mb__78e175');

		return $this->jsonTrue($res);

	}

	public function idp_new(SyncTransactionRequest $request)
	{
		$input = $request->validated();

		$data = (new IDPActualController())->get_data_sync_idp_new($request, $input['id'], isset($input["id_target"]) ? $input["id_target"] : [], isset($input["id_actual"]) ? $input["id_actual"] : [], isset($input["id_actual_review"]) ? $input["id_actual_review"] : []);

		$res['data'] = $data;
		$res['total_data'] = count($data);
		$res['message'] = __('domain.sync_idp_successfully_de9c82');
		return $this->jsonTrue($res);
	}

	public function idpPhoto(SyncPhotoRequest $request)
	{
		$ids = $request->validated()['id'];
		$data = [];

		if (count($ids) > 0) {
			$data = (new IDPActualController())->storageData($ids, false);
		}

		$res['data'] = $data;
		$res['message'] = __('domain.get_employee_idp_success_cce18d');
		return $this->jsonTrue($res);
	}

	public function talent_development_new(SyncTalentDevelopmentRequest $request)
	{
		$input = $request->validated();

		$data = (new TalentDevelopmentActualController())->get_data_sync_td_new($request, $input['id'], isset($input["id_target"]) ? $input["id_target"] : [], isset($input["id_actual"]) ? $input["id_actual"] : [], isset($input["id_actual_review"]) ? $input["id_actual_review"] : [], isset($input["id_penilaian"]) ? $input["id_penilaian"] : []);

		$res['data'] = $data;
		$res['total_data'] = count($data);
		$res['message'] = __('domain.sync_talent_development_successfully_a4aa7b');
		return $this->jsonTrue($res);
	}

	public function talentDevelopmentPhoto(SyncPhotoRequest $request)
	{
		$ids = $request->validated()['id'];
		$data = [];

		if (count($ids) > 0) {
			$data = (new TalentDevelopmentActualController())->storageData($ids, false);
		}

		$res['data'] = $data;
		$res['message'] = __('domain.get_employee_talent_development_success_6df868');
		return $this->jsonTrue($res);
	}

	public function employee_new(SyncEmployeeRequest $request)
	{
		$input = $request->validated();

		$employees = $this->getDataNew($request, $input, 'employees_and_others');

		$res['data'] = $employees;
		$res['total_data'] = count($employees);
		$res['total_employee'] = count($employees);
		$res['size_employee'] = mb_strlen(json_encode($employees, JSON_NUMERIC_CHECK), $this->base->encoding);
		$res['size_encoding'] = $this->base->encoding;

		$res['message'] = __('domain.sync_employee_successfully_7647c3');
		return $this->jsonTrue($res);
	}

	public function pdr_new(SyncTransactionRequest $request)
	{
		$input = $request->validated();

		$nik = $this->getDataNew($request, $input, 'get_team');

		$nik_all = [];
		foreach ($nik as $n) {
			$nik_all[] = $n->resource->nik;
		}

		$pdr = TrnPDRModel::whereIn('nik_staff', $nik_all)->whereNotIn('id', $input["id"])->get();

		$res['data'] = $pdr;
		$res['total_data'] = count($pdr);
		$res['message'] = __('domain.sync_pdr_successfully_91a90d');
		return $this->jsonTrue($res);
	}

	public function assessment_new(SyncAssessmentRequest $request)
	{
		$input = $request->validated();

		$nik = $this->getDataNew($request, $input, 'get_team');

		$nik_all = [];
		foreach ($nik as $n) {
			$nik_all[] = $n->resource->nik;
		}

		$assessment = BiodataModel::with([
			'assessments.details.group',
			'assessments.details.detail'
		])->whereHas('assessments')->whereIn('nik', $nik_all)
			->get()
			->flatMap(function ($bio) {
				return $bio->assessments->map(function ($item) {
					return [
						"id" => (string)$item->id,
						"tahun" => $item->year,
						"nik" => $item->nik,
						"nama" => $item->nama,
						"summary" => $item->summary,
						"details" => $item->details->map(function ($d) {
							return [
								"id" => (string)$d->id,
								"id_trn_assessment" => (string)$d->id_trn_assessment,
								"kode_assessment_group" => $d->kode_assessment_group,
								"nama_assessment_group" => $d->group->nama ?? null,
								"kode_assessment_detail" => $d->kode_assessment_detail,
								"nama_assessment_detail" => $d->detail->nama ?? null,
							];
						})->values(),
					];
				});
			})
			->values();

		$res["data"] = count($assessment) > 0 ? $assessment : [];
		return $this->jsonTrue($res);
	}

	public function education_new(SyncTransactionRequest $request)
	{
		$input = $request->validated();

		$roles = Roles00EmployeeModel::where('nik', $this->getNik($request->bearerToken()))->first();
		$nik = isset($roles) ? [] : $this->getDataNew($request, $input, 'get_team');

		$data = $this->getEducationData($roles, $nik, $input['id']);

		$res['data'] = $data;
		$res['total_data'] = count($data);
		$res['message'] = __('domain.sync_employee_education_successfully_c829dd');
		return $this->jsonTrue($res);
	}

	public function jobExperience_new(SyncTransactionRequest $request)
	{
		$input = $request->validated();

		$roles = Roles00EmployeeModel::where('nik', $this->getNik($request->bearerToken()))->first();
		$nik = isset($roles) ? [] : $this->getDataNew($request, $input, 'get_team');

		$data = $this->getJobExperienceData($roles, $nik, $input['id']);

		$res['data'] = $data;
		$res['total_data'] = count($data);
		$res['message'] = __('domain.sync_job_experience_successfully_39e381');
		return $this->jsonTrue($res);
	}

	public function jobHistory_new(SyncTransactionRequest $request)
	{
		$data = $this->getJobHistoryData();

		$res['data'] = $data;
		$res['total_job_history'] = count($data);
		$res['size_job_history'] = mb_strlen(json_encode($data, JSON_NUMERIC_CHECK), $this->base->encoding);
		$res['size_encoding'] = $this->base->encoding;
		$res['message'] = __('domain.sync_job_history_successfully_45629f');
		return $this->jsonTrue($res);
	}

	public function pa_point(SyncTransactionRequest $request)
	{
		$input = $request->validated();

		$roles = Roles00EmployeeModel::where('nik', $this->getNik($request->bearerToken()))->first();
		$nik = isset($roles) ? [] : $this->getDataNew($request, $input, 'get_team');

		$data = $this->getPaPointData($nik, $input['id']);

		$res['data'] = $data;
		$res['total_data'] = count($data);
		$res['message'] = __('domain.sync_pa_point_successfully_66f378');
		return $this->jsonTrue($res);
	}

	public function employeePhoto(SyncEmployeePhotoRequest $request)
	{
		$niks = $request->validated()['nik'];
		$data = [];

		if (count($niks) > 0) {
			$Biodata = new BiodataModel();
			$emp = $Biodata->getDataByNiks($niks);
			$data = $this->storageData($emp, 'employee_photo', 'nik');
		}

		$res['data'] = $data;
		$res['total_data'] = count($data);
		$res['message'] = __('domain.get_employee_photo_success_dba33f');
		return $this->jsonTrue($res);
	}

	public function notes(SyncTransactionRequest $request)
	{
		$input = $request->validated();
		$user_nik = $this->getNik($request->bearerToken());

		$data = TrnNotes01Model::with('files')->where('nik', $user_nik)->whereNotIn('id', $input["id"])->where('is_active', 1)->get()->map(function ($item) {

			$image_base64 = [];

			foreach ($item->files as $file) {
				if (file_exists($file->file_path)) {
					$image_base64[] = base64_encode(file_get_contents($file->file_path));
				}
			}

			return [
				"id" => (string)$item->id,
				"notes" => $item->notes,
				"publish_date" => $item->publish_date,
				"image_base64" => $image_base64,
			];
		});

		$res['total_data'] = count($data);
		$res['data'] = $data;
		$res['message'] = __('domain.sync_notes_successfully_655299');
		return $this->jsonTrue($res);
	}

	public function knowledge(SyncKnowledgeRequest $request)
	{
		$input = $request->validated();

		$Knowledge01 = new TrnKnowledge01Model();
		$Knowledge02 = new TrnKnowledge02Model();
		$Knowledge03 = new TrnKnowledge03Model();
		$data = $Knowledge01->getDataSync($input["id"]);
		if (count($data) > 0) {
			foreach ($data as $key => $value) {
				$detail = $Knowledge03->getData($value->id);
				$detail_like_view = [];
				if (count($detail) > 0) {
					foreach ($detail as $v) {
						array_push($detail_like_view, new KnowledgeDetailResource((object)$v));
					}
				}
				$data[$key]->detail_like_view = $detail_like_view;
				$data[$key]->image = '';
				$images = $Knowledge02->getData($value->id);
				if (count($images) > 0) {
					foreach ($images as $v) {
						$base64Photo = $this->base64ImageWithId($v->knowledge_id_01, $v->file_path);
						$data[$key]->image = $base64Photo;
					}
				}
			}
		}

		$res['total_data'] = count($data);
		$res['data'] = $data;
		$res['message'] = __('domain.sync_knowledge_successfully_e05ef8');
		return $this->jsonTrue($res);
	}

	public function inspections(SyncInspectionRequest $request)
	{
		$input = $request->validated();
		$data = [];
		$ids = count($input['id']) > 0 ? $input['id'] : false;

		$user_nik = $this->getNik($request->bearerToken());
		if (count($input['locations']) > 0) {
			// informance used getEmployeeAllowAccess($locations, $nik), a location-based access check built on the old
			// hr_master structure (getData / getCurrentJob). The user's team from getDataNew replaces it.
			$niks = [];
			foreach ($this->getDataNew($request, $input, 'get_team') as $n) {
				$niks[] = $n->resource->nik;
			}
			if (count($niks) > 0) {
				$Inspection = new TrnInspection01Model();
				$data = $Inspection->getDataSync($user_nik, $ids, $niks);
				if (count($data) > 0) {
					foreach ($data as $key => $value) {
						$photos = TrnInspection02Model::where('inspection_id_01', $value->id)->get();
						$data[$key]->has_photo = count($photos) > 0 ? true : false;
					}
				}
			}
		}

		$res['data'] = $data;
		$res['total_data'] = count($data);
		$res['message'] = __('domain.sync_inspections_successfully_f6500b');
		return $this->jsonTrue($res);
	}

	public function inspectionPhoto(SyncInspectionPhotoRequest $request)
	{
		$ids = $request->validated()['inspection_id_01'];
		$data = [];

		if (count($ids) > 0) {
			$InspectionPhoto = new TrnInspection02Model();
			$photos = $InspectionPhoto->getData($ids);
			$dt = [];
			if (count($photos) > 0) {
				$id_01_arr = array_column($photos->toArray(), 'inspection_id_01');
				$id_01_arr = array_unique($id_01_arr);
				foreach ($id_01_arr as $v) {
					$arr_photo = [];
					foreach ($photos as $value) {
						if ($value->inspection_id_01 == $v) {
							$base64Photo = $this->base64ImageWithId($v, $value->file_path);
							if ($base64Photo) {
								array_push($arr_photo, $base64Photo);
							}
						}
					}
					$dt['inspection_id_01'] = $v;
					$dt['photo'] = $arr_photo;
					array_push($data, $dt);
				}
			}
		}

		$res['data'] = $data;
		// informance's jsonTrueNew added total_data automatically
		$res['total_data'] = count($data);
		$res['message'] = __('domain.success_get_inspection_photo_02f5ae');
		return $this->jsonTrue($res);
	}

	// ---------------------------------------------------------------------------------------------
	// Face Card online mode (informance V1: GET basic_info, pdr/{nik}, pa_point_by_nik/{nik}, assessment/{nik}).
	// Only the user, a subordinate in their branch, or anyone for super admin (roles_00_employee); otherwise 403.
	// ---------------------------------------------------------------------------------------------

	/** GET /basic_info?nik= — job history (same timeline as sync/jobHistory_new), job experience and education of one person. */
	public function basic_info(Request $request)
	{
		$nik = (string)$request->query('nik', '');
		if ($nik === '') return $this->jsonFalse(__('domain.the_nik_field_is_required_675513'));
		if (!$this->can_see_employee((string)$this->getNik($request->bearerToken()), $nik)) return $this->jsonFalse(__('domain.employee_is_not_your_team_member_0c61c9'), 403);

		$experience = TrnJobExperienceModel::where('nik', $nik)->get()->map(fn($item) => [
			"id" => (string)$item->id,
			"nik" => (string)$item->nik,
			"nama_jabatan" => (string)$item->nama_jabatan,
			"nama_perusahaan" => (string)$item->nama_perusahaan,
			"tahun_awal" => (string)Carbon::parse($item->tanggal_awal)->year,
			"tahun_akhir" => (string)Carbon::parse($item->tanggal_akhir)->year,
		])->values();

		$education = TrnEducationModel::with(['institusi', 'jurusan'])->where('nik', $nik)->get()->map(fn($item) => [
			"id" => (string)$item->id,
			"nik" => (string)$item->nik,
			"nama_pendidikan" => (string)$item->tingkat_pendidikan,
			"nama_jurusan" => (string)($item->jurusan->nama ?? ""),
			"nama_institusi" => (string)($item->institusi->nama ?? ""),
			"tahun_awal" => (string)$item->tahun_mulai,
			"tahun_akhir" => (string)$item->tahun_akhir,
		])->values();

		return $this->jsonTrue([
			"data" => [
				"job_history" => $this->getJobHistoryData($nik),
				"job_experience" => $experience,
				"education" => $education,
			],
			"message" => __('domain.get_basic_info_successfully_b3e4e9'),
		]);
	}

	/** GET /pdr/{nik} — PDR of one person (same rows as sync/pdr_new). */
	public function pdr_nik(Request $request, $nik)
	{
		if (!$this->can_see_employee((string)$this->getNik($request->bearerToken()), (string)$nik)) return $this->jsonFalse(__('domain.employee_is_not_your_team_member_0c61c9'), 403);

		return $this->jsonTrue(["data" => TrnPDRModel::where('nik_staff', $nik)->get(), "message" => __('domain.get_pdr_successfully_ed03d0')]);
	}

	/** GET /pa_point_by_nik/{nik} — PA points of one person, newest year first. */
	public function pa_point_by_nik(Request $request, $nik)
	{
		if (!$this->can_see_employee((string)$this->getNik($request->bearerToken()), (string)$nik)) return $this->jsonFalse(__('domain.employee_is_not_your_team_member_0c61c9'), 403);

		$data = PaPointModel::where('nik', $nik)->get()->map(fn($item) => [
			"id" => (string)$item->id,
			"nik" => (string)$item->nik,
			"year" => (string)$item->year,
			"performance" => (string)$item->performance,
		])->sortByDesc('year')->values();

		return $this->jsonTrue(["data" => $data, "total_data" => count($data), "message" => __('domain.get_pa_point_success_9c2333')]);
	}

	/**
	 * GET /assessment/{nik} — assessments of one person, same shape as sync/assessment_new.
	 * (informance's AssessmentController::show is commented out; this follows its sync output instead.)
	 */
	public function assessment_nik(Request $request, $nik)
	{
		if (!$this->can_see_employee((string)$this->getNik($request->bearerToken()), (string)$nik)) return $this->jsonFalse(__('domain.employee_is_not_your_team_member_0c61c9'), 403);

		$data = BiodataModel::with(['assessments.details.group', 'assessments.details.detail'])->where('nik', $nik)->get()
			->flatMap(fn($bio) => $bio->assessments->map(fn($item) => [
				"id" => (string)$item->id,
				"tahun" => $item->year,
				"nik" => $item->nik,
				"nama" => $item->nama,
				"summary" => $item->summary,
				"details" => $item->details->map(fn($d) => [
					"id" => (string)$d->id,
					"id_trn_assessment" => (string)$d->id_trn_assessment,
					"kode_assessment_group" => $d->kode_assessment_group,
					"nama_assessment_group" => $d->group->nama ?? null,
					"kode_assessment_detail" => $d->kode_assessment_detail,
					"nama_assessment_detail" => $d->detail->nama ?? null,
				])->values(),
			]))->sortByDesc('tahun')->values();

		return $this->jsonTrue(["data" => $data, "message" => __('domain.get_assessment_successfully_9535e9')]);
	}
}
