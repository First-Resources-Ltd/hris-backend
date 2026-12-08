<?php

namespace App\Http\Controllers;

use App\Models\ActivityModel;
use App\Models\BiodataModel;
use App\Models\HotelModel;
use App\Models\KeluargaModel;
use App\Models\KotaModel;
use App\Models\ProvinsiModel;
use App\Models\TrnActivityModel;
use App\Models\TrnAkomodasiModel;
use App\Models\TrnAttendanceModel;
use App\Models\TrnCutiDetailModel;
use App\Models\TrnCutiModel;
use App\Models\TrnDinasModel;
use App\Models\TrnDinasNewModel;
use App\Models\TrnHariLiburModel;
use App\Models\TrnIzinDetailModel;
use App\Models\TrnIzinModel;
use App\Models\TrnMedicalModel;
use App\Models\TrnTalentRequestModel;
use App\Models\TrnTransportModel;
use App\Models\User;
use App\Services\AttendanceCancellationService;
use App\Services\AttendanceCorrectionService;
use App\Services\CityCountryLabel;
use App\Services\LeaveApprovalService;
use App\Services\LeaveCancellationService;
use App\Services\LeaveSaldoService;
use App\Services\MassLeaveService;
use App\Services\ApprovalEmailService;
use App\Services\ApprovalNudgeService;
use App\Services\ApprovalRefusal;
use App\Services\MedicalApprovalService;
use App\Services\MedicalCancellationService;
use App\Services\MedicalSaldoService;
use App\Services\RequestDecisionService;
use App\Services\ShiftService;
use App\Services\TransactionNotificationService;
use App\Support\PositionName;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class GeneralController extends BaseController
{
	private const TRN_LABELS = RequestDecisionService::LABELS;

	public function get_holiday(Request $request)
	{
		$holiday = TrnHariLiburModel::orderBy('date')->get()->map(fn($item) => array_merge($item->toArray(), ["is_mass_leave" => false]));

		// Cuti bersama yang tidak memotong cuti hanya tampil untuk karyawan yang diliburkan (bukan exception)
		$nik = (string)$this->getNik($request->bearerToken());
		$taken = $holiday->pluck('date')->flip();
		foreach (app(MassLeaveService::class)->forNik($nik) as $date => $name) {
			if (!isset($taken[$date])) {
				$holiday->push(["id" => null, "date" => $date, "deskripsi" => $name, "created_at" => null, "updated_at" => null, "is_mass_leave" => true]);
			}
		}

		$res["data"] = $holiday->sortBy('date')->values();
		$this->jsonTrue($res);
	}

	public function get_city(Request $request)
	{
		## city_only=1 hides the rows that are a whole province (config dinas.province_level_kota), for the Dinas city pickers
		// $city_only = filter_var($request->query('city_only'), FILTER_VALIDATE_BOOLEAN);
		$city_only = true;
		## domestic=1 keeps only the cities whose province is in Indonesia (config dinas.domestic_negara), for a Domestic trip
		$domestic = filter_var($request->query('domestic'), FILTER_VALIDATE_BOOLEAN);
		## kode_negara=GRM or GRM,CHN or kode_negara[]=GRM keeps the cities whose province belongs to those mst_negara countries
		$kode_negara = $request->query('kode_negara');
		/** @var list<string> $negara */
		$negara = array_values(array_filter(array_map(fn(mixed $x): string => trim((string) $x), array_filter(is_array($kode_negara) ? $kode_negara : explode(',', (string) $kode_negara), 'is_scalar')), fn(string $x): bool => $x !== ''));
		## area=national: the cities offered on a National (between provinces) Domestic trip, mst_kota.is_kota_besar = 1;
		## searching a regency also returns the cities of its province, with "includes" naming the regency (ketapang -> Pontianak).
		## area=regional (&kode_provinsi=KALBAR): the cities offered on a Regional (inside one province) trip, mst_kota.tampil_regional = 1.
		## Both are Domestic. See docs/sql/2026-11-16-dinas-domestic-area.sql.
		## area=international: the cities offered on an International trip, the big cities of every country (mst_kota.is_kota_besar = 1),
		## Indonesian ones included. See docs/sql/2026-11-23-dinas-international-big-cities.sql.
		$area = strtolower(trim((string) $request->query('area')));
		$area = in_array($area, ['national', 'regional', 'international'], true) ? $area : '';
		$domestic = $domestic || in_array($area, ['national', 'regional'], true);
		$provinsi = trim((string) $request->query('kode_provinsi'));
		$text = trim((string) $request->query('text'));
		## only active cities: rows that are not a kab/kota (aktif = 0) stay in mst_kota for old records but are not on offer
		$city = KotaModel::where('aktif', 1)->when($city_only, function ($query) {
			$query->whereNotIn('kode', config('dinas.province_level_kota'));
		})->when($domestic, function ($query) {
			$query->whereIn('kode_provinsi', ProvinsiModel::select('kode')->where('kode_negara', config('dinas.domestic_negara')));
		})->when($negara !== [], function ($query) use ($negara) {
			$query->whereIn('kode_provinsi', ProvinsiModel::select('kode')->whereIn('kode_negara', $negara));
		})->when($area === 'national' || $area === 'international', function ($query) {
			$query->where('is_kota_besar', 1);
		})->when($area === 'regional', function ($query) {
			$query->where('tampil_regional', 1);
		})->when($provinsi !== '', function ($query) use ($provinsi) {
			$query->where('kode_provinsi', $provinsi);
		})->when($text !== '', function ($query) use ($text, $area) {
			$query->where(function ($q) use ($text, $area) {
				$q->where('kode', 'LIKE', "%$text%")->orWhere('nama', 'LIKE', "%$text%");
				if ($area === 'national' || $area === 'international') {
					## International: only Indonesian regencies, foreign cities mostly share the "(none)" province.
					$q->orWhereIn('kode_provinsi', KotaModel::select('kode_provinsi')->where('aktif', 1)->where('is_kota_besar', 0)->where('nama', 'LIKE', "%$text%")
						->whereIn('kode_provinsi', ProvinsiModel::select('kode')->where('kode_negara', config('dinas.domestic_negara'))));
				}
			});
		});

		$limit = (int) $request->query('limit');
		$limit = $limit < 1 ? 20 : min($limit, 100);
		$city = $city->where('aktif', 1)->orderBy('nama')->orderBy('kode')->paginate($limit, ['*'], 'page', max((int) $request->query('page'), 1));

		## the country code goes behind curated names ("Jakarta (ID)"); imported names already have it. Response only, mst_kota is not changed.
		$items = $city->items();
		/** @var \Illuminate\Support\Collection<string, ?string> $negara_by_province */
		$provinces = ProvinsiModel::whereIn('kode', array_values(array_unique(array_map(fn(KotaModel $x): string => (string) $x->kode_provinsi, $items))))->get(['kode', 'nama', 'kode_negara'])->keyBy('kode');
		## National search by a regency name: the regencies of each province that matched, for "includes" ("Pontianak · includes Ketapang")
		/** @var array<string, list<string>> $includes */
		$includes = [];
		if (($area === 'national' || $area === 'international') && $text !== '') {
			foreach (KotaModel::where('aktif', 1)->where('is_kota_besar', 0)->where('nama', 'LIKE', "%$text%")
				->whereIn('kode_provinsi', $provinces->filter(fn($x) => $x->kode_negara === config('dinas.domestic_negara'))->keys())->orderBy('nama')->get(['nama', 'kode_provinsi']) as $match) {
				$includes[(string) $match->kode_provinsi][] = (string) $match->nama;
			}
		}
		$label = new CityCountryLabel();
		foreach ($items as $item) {
			$province = $provinces[(string) $item->kode_provinsi] ?? null;
			$own_match = $text === '' || stripos((string) $item->nama, $text) !== false || stripos((string) $item->kode, $text) !== false;
			$item->includes = $own_match ? null : implode(', ', array_slice($includes[(string) $item->kode_provinsi] ?? [], 0, 3));
			$item->nama_provinsi = $province?->nama;
			$item->nama = $label->label((string) $item->nama, (string) $item->kode, $province?->kode_negara, $domestic);
		}

		$res["data"] = $items;
		$res["has_more"] = $city->hasMorePages();
		$res["current_page"] = $city->currentPage();
		$res["last_page"] = $city->lastPage();
		$res["total"] = $city->total();
		$res["per_page"] = $city->perPage();
		$this->jsonTrue($res);
	}

	## GET get_province?text=: Indonesian provinces for the Regional (inside one province) trip picker, with the number of
	## cities offered on a Regional trip (mst_kota.tampil_regional = 1). Provinces without such a city are left out.
	public function get_province(Request $request): void
	{
		$kota = (new KotaModel())->getTable();
		$provinsi = (new ProvinsiModel())->getTable();
		$text = trim((string) $request->query('text'));

		$res['data'] = DB::table($provinsi . ' as p')
			->join($kota . ' as k', 'k.kode_provinsi', '=', 'p.kode')
			->where('p.kode_negara', config('dinas.domestic_negara'))->where('p.aktif', 1)
			->where('k.aktif', 1)->where('k.tampil_regional', 1)
			->when($text !== '', fn($q) => $q->where('p.nama', 'LIKE', "%$text%"))
			->groupBy('p.kode', 'p.nama')->orderBy('p.nama')
			->get(['p.kode', 'p.nama', DB::raw('COUNT(*) as jumlah_kota')])
			->map(fn(object $row): array => ['kode' => $row->kode, 'nama' => $row->nama, 'jumlah_kota' => (int) $row->jumlah_kota])
			->values();
		$this->jsonTrue($res);
	}

	## ini untuk filter hotel
	## filter level jabatan selalu; filter lokasi kalau ada ?city_code=
	## (kode provinsi ikut menampilkan hotel di kota-kota provinsi itu)
	public function get_hotel(Request $request)
	{
		$token = $request->bearerToken();
		$nik = $this->getNik($token);
		$biodata = BiodataModel::with('riwayat_tingkat_jabatan')->where('nik', $nik)->first();

		$job_level = (ord($biodata->riwayat_tingkat_jabatan->kode_tingkat_jabatan[0]) - 64) * 100 + intval(substr($biodata->riwayat_tingkat_jabatan->kode_tingkat_jabatan, 1));

		$hotel = HotelModel::query();
		$city_code = $request->query('city_code');
		if (!empty($city_code)) {
			// Boleh beberapa kode dipisah koma (semua kota tujuan perjalanan).
			$codes = array_values(array_filter(array_map('trim', explode(',', $city_code))));
			$city_codes = KotaModel::whereIn('kode', $codes)->orWhereIn('kode_provinsi', $codes)->pluck('kode')->merge($codes)->unique()->values();
			$hotel->whereIn('kode_kota', $city_codes);
		}

		$hotel = $hotel->get()->map(function ($item) use ($job_level) {
			$fromVal = (ord($item->from_job_level[0]) - 64) * 100 + intval(substr($item->from_job_level, 1));
			$toVal = (ord($item->to_job_level[0]) - 64) * 100 + intval(substr($item->to_job_level, 1));

			if ($job_level >= $fromVal && $job_level <= $toVal) {
				return [
					"hotel_code" => $item->kode,
					"hotel_name" => $item->nama,
					"city_code" => $item->kode_kota,
				];
			} else {
				return null;
			}
		});

		$hotel = $hotel->filter(function ($value) {
			return !is_null($value);
		})->values();

		$res["data"] = $hotel;
		$this->jsonTrue($res);
	}

	public function get_family_member(Request $request)
	{
		$token = $request->bearerToken();
		$nik = $this->getNik($token);

		// Pasangan lalu anak < 23 tahun; aturan per tipe medical (probation, is_spouse / is_child) ada di get_medical_type.family_ids
		$res["data"] = app(MedicalSaldoService::class)->family((string)$nik)->map(fn($k) => [
			"id" => $k->id,
			"nama_lengkap" => $k->nama_keluarga,
			"hubungan" => $k->relasi
		])->values();
		$this->jsonTrue($res);
	}

	private function get_team($nik, $map, &$result = [], &$visited = [])
	{
		if (isset($visited[$nik])) {
			return;
		}

		$visited[$nik] = true;

		if (!isset($map[$nik])) {
			return;
		}

		foreach ($map[$nik] as $emp) {
			$result[] = $emp;
			$this->get_team($emp->nik, $map, $result, $visited);
		}
	}

	public function get_bawahan(Request $request)
	{
		$token = $request->bearerToken();
		$nik = $this->getNik($token);

		$biodata = DB::select("SELECT * FROM mst_biodata ");

		$map = [];

		foreach ($biodata as $bio) {
			$map[$bio->nik_superior_01][] = $bio;
			$map[$bio->nik_superior_02][] = $bio;
		}

		$data = [];
		$visited = [];
		$this->get_team($nik, $map, $data, $visited);

		return $data;
	}

	public function get_approval_bawahan(Request $request)
	{
		$token = $request->bearerToken();
		$nik = $this->getNik($token);

		$data = DB::select("SELECT * FROM mst_biodata WHERE nik_superior_01 = '" . $nik . "' OR nik_superior_02 = '" . $nik . "'");

		return $data;
	}

	/**
	 * Siapa yang akan memutuskan pengajuan karyawan, ditampilkan mobile sebelum submit:
	 * - superiors: atasan (mst_biodata.nik_superior_01 / _02), salah satu cukup untuk approve
	 * - unpaid_leave_approver: penyetuju final cuti dengan hari potong gaji (null = belum di-setting)
	 * Tahap HR (medical, attendance, booking transport / hotel) tidak punya orang tertentu, mobile menulis "HR".
	 */
	public function approver(Request $request)
	{
		$nik = (string)$this->getNik($request->bearerToken());
		$biodata = BiodataModel::where('nik', $nik)->first(['nik', 'nik_superior_01', 'nik_superior_02']);
		$superiors = collect([$biodata?->nik_superior_01, $biodata?->nik_superior_02])->filter()->map(fn($n) => (string)$n)->unique()->values();
		$unpaid = app(LeaveSaldoService::class)->potongGajiApprover($nik);

		$people = BiodataModel::with('riwayat_posisi.trn_posisi.posisi')->whereIn('nik', $superiors->concat([$unpaid])->filter()->unique()->values()->all())->get()
			->keyBy(fn($b) => (string)$b->nik);
		$titles = PositionName::forNiks($people->keys()->all());
		$person = function ($n) use ($people, $titles) {
			$b = isset($n) ? $people->get((string)$n) : null;
			return isset($b) ? [
				"nik" => (string)$b->nik,
				"nama" => trim((string)$b->nama),
				"jabatan" => $titles[(string)$b->nik] ?? $b->riwayat_posisi?->trn_posisi?->posisi?->nama
			] : null;
		};

		$res["data"] = [
			"superiors" => $superiors->map($person)->filter()->values(),
			"unpaid_leave_approver" => $person($unpaid)
		];
		$this->jsonTrue($res);
	}

	public function get_trn_approval(Request $request)
	{
		$nik = array_column($this->get_approval_bawahan($request), 'nik');
		$my_nik = (string)$this->getNik($request->bearerToken());

		// Cuti: tahap atasan untuk bawahan (pengajuan baru, atau permintaan pembatalan cuti yang sudah di-approve),
		// plus tahap final (hari potong gaji) yang penyetujunya saya
		$cuti_superior = TrnCutiModel::with([
			'cuti_detail.activity',
			'cuti_image',
			'biodata'
		])->whereIn('nik', $nik)->pendingSuperior()->get();

		$saldo = app(LeaveSaldoService::class);
		$cuti_final = TrnCutiModel::with([
			'cuti_detail.activity',
			'cuti_image',
			'biodata'
		])->pendingFinal()
			->get()->filter(fn($item) => !LeaveSaldoService::cancelPending($item) && $saldo->potongGajiApprover((string)$item->nik) === $my_nik);

		$trn_cuti = $cuti_superior->concat($cuti_final)->unique('id')->values()->map(function ($item) {

			$date = $item->cuti_detail->pluck('date');
			$activity_name = array_unique($item->cuti_detail->pluck('activity.nama')->toArray());
			$act_name = null;
			$act_id = null;

			foreach ($activity_name as $name) {
				if (!isset($act_name)) {
					$act_name = $name;
				} else {
					$act_name = $act_name . ", " . $name;
				}
			}

			$activity_id = $item->cuti_detail->pluck('activity.kode')->toArray();

			foreach ($activity_id as $id) {
				$act_id = $id;
			}

			return [
				"id" => (string)$item->id,
				"request_date" => $item->created_at?->format('Y-m-d'),
				"nik" => $item->nik,
				"nama" => $item->biodata->nama,
				"activity_id" => (string)$act_id,
				"activity_name" => $act_name,
				"start_date" => Carbon::parse($date->min(fn($d) => Carbon::parse($d)))->format('Y-m-d'),
				"end_date" => Carbon::parse($date->max(fn($d) => Carbon::parse($d)))->format('Y-m-d'),
				"deskripsi" => $item->reason,
				"start_time" => null,
				"end_time" => null,
				"purpose" => null,
				"departure_city" => null,
				"arrival_city" => null,
				"id_keluarga" => null,
				"nama_keluarga" => null,
				"id_medical_type" => null,
				"claim_type" => null,
				"claim_amount" => null,
				"diagnosa" => null,
				"employee_photo" => $this->file_exists_check($item->nik, 'employee_photo'),
				"image" => $item->cuti_image->pluck('image_path')->toArray(),
				"type" => "cuti",
				"status" => LeaveSaldoService::cancelPending($item) ? "Cancel Requested" : LeaveSaldoService::status($item),
				// superior = menunggu atasan, final = sudah disetujui atasan, menunggu penyetuju potong gaji,
				// cancel = cuti sudah di-approve, karyawan meminta pembatalan (approve = cuti dibatalkan)
				"approval_stage" => LeaveSaldoService::cancelPending($item) ? "cancel" : (isset($item->approved_at) ? "final" : "superior"),
				"cancel_reason" => LeaveSaldoService::cancelPending($item) ? $item->cancel_request_reason : null,
				"updated_at" => $item->updated_at?->format("Y-m-d H:i:s")
			];

		})->toArray();

		$trn_cuti_all = TrnCutiModel::with([
			'cuti_detail.activity',
			'cuti_image',
			'biodata'
		])->whereIn('nik', $nik)->get()->map(function ($item) {

			$date = $item->cuti_detail->pluck('date');
			$activity_name = array_unique($item->cuti_detail->pluck('activity.nama')->toArray());
			$act_name = null;
			$act_id = null;

			foreach ($activity_name as $name) {
				if (!isset($act_name)) {
					$act_name = $name;
				} else {
					$act_name = $act_name . ", " . $name;
				}
			}

			$activity_id = $item->cuti_detail->pluck('activity.kode')->toArray();

			foreach ($activity_id as $id) {
				$act_id = $id;
			}

			return [
				"id" => (string)$item->id,
				"request_date" => $item->created_at?->format('Y-m-d'),
				"nik" => $item->nik,
				"nama" => $item->biodata->nama,
				"activity_id" => (string)$act_id,
				"activity_name" => $act_name,
				"start_date" => Carbon::parse($date->min(fn($d) => Carbon::parse($d)))->format('Y-m-d'),
				"end_date" => Carbon::parse($date->max(fn($d) => Carbon::parse($d)))->format('Y-m-d'),
				"deskripsi" => $item->reason,
				"start_time" => null,
				"end_time" => null,
				"purpose" => null,
				"departure_city" => null,
				"arrival_city" => null,
				"id_keluarga" => null,
				"nama_keluarga" => null,
				"id_medical_type" => null,
				"claim_type" => null,
				"claim_amount" => null,
				"diagnosa" => null,
				"type" => "cuti",
				"employee_photo" => $this->file_exists_check($item->nik, 'employee_photo'),
				"image" => $item->cuti_image->pluck('image_path')->toArray(),
				"updated_at" => $item->updated_at?->format("Y-m-d H:i:s")
			];

		})->toArray();

		$trn_izin = TrnIzinModel::with([
			'izin_detail.activity',
			'izin_image',
			'biodata'
		])->whereIn('nik', $nik)
			// pengajuan baru, atau permintaan pembatalan izin yang sudah di-approve
			->pendingSuperior()->get()->map(function ($item) {

			$date = $item->izin_detail->pluck('date');
			$start_time = $item->izin_detail->pluck('start_time');
			$end_time = $item->izin_detail->pluck('end_time');
			$activity_name = array_unique($item->izin_detail->pluck('activity.nama')->toArray());
			$act_name = null;
			$act_id = null;

			$format_start = optional(
				$start_time->filter()->min(fn($d) => Carbon::parse($d))
			)->format('H:i:s');

			$format_end = optional(
				$end_time->filter()->min(fn($d) => Carbon::parse($d))
			)->format('H:i:s');

			foreach ($activity_name as $name) {
				if (!isset($act_name)) {
					$act_name = $name;
				} else {
					$act_name = $act_name . ", " . $name;
				}
			}

			$activity_id = $item->izin_detail->pluck('activity.kode')->toArray();

			foreach ($activity_id as $id) {
				$act_id = $id;
			}

			return [
				"id" => (string)$item->id,
				"request_date" => $item->created_at?->format('Y-m-d'),
				"nik" => $item->nik,
				"nama" => $item->biodata->nama,
				"activity_id" => (string)$act_id,
				"activity_name" => $act_name,
				"start_date" => Carbon::parse($date->min(fn($d) => Carbon::parse($d)))->format('Y-m-d'),
				"end_date" => Carbon::parse($date->max(fn($d) => Carbon::parse($d)))->format('Y-m-d'),
				"deskripsi" => $item->reason,
				"start_time" => $format_start,
				"end_time" => $format_end,
				"purpose" => null,
				"departure_city" => null,
				"arrival_city" => null,
				"id_keluarga" => null,
				"nama_keluarga" => null,
				"id_medical_type" => null,
				"claim_type" => null,
				"claim_amount" => null,
				"diagnosa" => null,
				"type" => "izin",
				"status" => LeaveSaldoService::cancelPending($item) ? "Cancel Requested" : "Pending",
				"approval_stage" => LeaveSaldoService::cancelPending($item) ? "cancel" : "superior",
				"cancel_reason" => LeaveSaldoService::cancelPending($item) ? $item->cancel_request_reason : null,
				"employee_photo" => $this->file_exists_check($item->nik, 'employee_photo'),
				"image" => $item->izin_image->pluck('image_path')->toArray(),
				"updated_at" => $item->updated_at?->format("Y-m-d H:i:s")
			];

		})->toArray();

		$trn_izin_all = TrnIzinModel::with([
			'izin_detail.activity',
			'izin_image',
			'biodata'
		])->whereIn('nik', $nik)->get()->map(function ($item) {

			$date = $item->izin_detail->pluck('date');
			$start_time = $item->izin_detail->pluck('start_time');
			$end_time = $item->izin_detail->pluck('end_time');
			$activity_name = array_unique($item->izin_detail->pluck('activity.nama')->toArray());
			$act_name = null;
			$act_id = null;

			$format_start = optional(
				$start_time->filter()->min(fn($d) => Carbon::parse($d))
			)->format('H:i:s');

			$format_end = optional(
				$end_time->filter()->min(fn($d) => Carbon::parse($d))
			)->format('H:i:s');

			foreach ($activity_name as $name) {
				if (!isset($act_name)) {
					$act_name = $name;
				} else {
					$act_name = $act_name . ", " . $name;
				}
			}

			$activity_id = $item->izin_detail->pluck('activity.kode')->toArray();

			foreach ($activity_id as $id) {
				$act_id = $id;
			}

			return [
				"id" => (string)$item->id,
				"request_date" => $item->created_at?->format('Y-m-d'),
				"nik" => $item->nik,
				"nama" => $item->biodata->nama,
				"activity_id" => (string)$act_id,
				"activity_name" => $act_name,
				"start_date" => Carbon::parse($date->min(fn($d) => Carbon::parse($d)))->format('Y-m-d'),
				"end_date" => Carbon::parse($date->max(fn($d) => Carbon::parse($d)))->format('Y-m-d'),
				"deskripsi" => $item->reason,
				"start_time" => $format_start,
				"end_time" => $format_end,
				"purpose" => null,
				"departure_city" => null,
				"arrival_city" => null,
				"id_keluarga" => null,
				"nama_keluarga" => null,
				"id_medical_type" => null,
				"claim_type" => null,
				"claim_amount" => null,
				"diagnosa" => null,
				"type" => "izin",
				"employee_photo" => $this->file_exists_check($item->nik, 'employee_photo'),
				"image" => $item->izin_image->pluck('image_path')->toArray(),
				"updated_at" => $item->updated_at?->format("Y-m-d H:i:s")
			];

		})->toArray();

		$trn_dinas = TrnDinasModel::with([
			'activity',
			'transport' => function ($query) {
				$query->with([
					'arrival',
					'departure'
				]);
			},
			'biodata'
		])->with('activity')->whereIn('nik', $nik)->pendingSuperior()->get()->map(function ($item) {

			$arrival = null;
			$departure = null;

			if (isset($item->transport)) {
				$arrival = $item->transport->pluck('arrival.nama')->toArray();
				$departure = $item->transport->pluck('departure.nama')->toArray();
			}

			return [
				"id" => (string)$item->id,
				"request_date" => $item->created_at?->format('Y-m-d'),
				"nik" => $item->nik,
				"nama" => $item->biodata->nama,
				"kode_activity" => (string)$item->kode_activity,
				"activity_name" => $item->activity->nama,
				"start_date" => $item->start_date,
				"end_date" => $item->end_date,
				"deskripsi" => $item->deskripsi,
				"start_time" => null,
				"end_time" => null,
				"purpose" => $item->tujuan_dinas,
				"departure_city" => $departure,
				"arrival_city" => $arrival,
				"id_keluarga" => null,
				"nama_keluarga" => null,
				"id_medical_type" => null,
				"claim_type" => null,
				"claim_amount" => null,
				"diagnosa" => null,
				"type" => "dinas",
				"employee_photo" => $this->file_exists_check($item->nik, 'employee_photo'),
				"image" => [],
				"updated_at" => $item->updated_at?->format("Y-m-d H:i:s")
			];

		})->toArray();

		$trn_dinas_all = TrnDinasModel::with([
			'activity',
			'transport' => function ($query) {
				$query->with([
					'arrival',
					'departure'
				]);
			},
			'biodata'
		])->with('activity')->whereIn('nik', $nik)->get()->map(function ($item) {

			$arrival = null;
			$departure = null;

			if (isset($item->transport)) {
				$arrival = $item->transport->pluck('arrival.nama')->toArray();
				$departure = $item->transport->pluck('departure.nama')->toArray();
			}

			return [
				"id" => (string)$item->id,
				"request_date" => $item->created_at?->format('Y-m-d'),
				"nik" => $item->nik,
				"nama" => $item->biodata->nama,
				"kode_activity" => (string)$item->kode_activity,
				"activity_name" => $item->activity->nama,
				"start_date" => $item->start_date,
				"end_date" => $item->end_date,
				"deskripsi" => $item->deskripsi,
				"start_time" => null,
				"end_time" => null,
				"purpose" => $item->tujuan_dinas,
				"departure_city" => $departure,
				"arrival_city" => $arrival,
				"id_keluarga" => null,
				"nama_keluarga" => null,
				"id_medical_type" => null,
				"claim_type" => null,
				"claim_amount" => null,
				"diagnosa" => null,
				"type" => "dinas",
				"employee_photo" => $this->file_exists_check($item->nik, 'employee_photo'),
				"image" => [],
				"updated_at" => $item->updated_at?->format('Y-m-d H:i:s')
			];

		})->toArray();

		$trn_medical = TrnMedicalModel::with([
			'detail.expense',
			'image',
			'medical_type',
			'keluarga',
			'biodata'
		])->whereIn('nik', $nik)->pendingSuperior()->get()->map(function ($item) {

			return [
				"id" => (string)$item->id,
				"request_date" => $item->created_at?->format('Y-m-d'),
				"nik" => $item->nik,
				"nama" => $item->biodata->nama,
				"activity_id" => null,
				"activity_name" => null,
				"start_date" => $item->start_date,
				"end_date" => $item->end_date,
				"deskripsi" => $item->deskripsi,
				"start_time" => null,
				"end_time" => null,
				"purpose" => null,
				"departure_city" => null,
				"arrival_city" => null,
				"id_keluarga" => isset($item->id_keluarga) ? (string)$item->id_keluarga : null,
				"nama_keluarga" => isset($item->keluarga) ? $item->keluarga->nama_keluarga : null,
				"id_medical_type" => (string)$item->kode_medical_type,
				"claim_type" => $item->medical_type->medical_type,
				"claim_amount" => $item->klaim_total_penyesuaian,
				"diagnosa" => $item->diagnosa,
				// Rawat inap: lama rawat dan biaya kamar per hari (klaim di atas hak kamar sudah diprorate di claim_amount)
				"hari" => $item->hari,
				"actual_biaya_kamar" => $item->actual_biaya_kamar,
				"type" => "medical",
				// cancel = klaim sudah di-approve, karyawan meminta pembatalan (approve = klaim dibatalkan, saldo kembali)
				"status" => LeaveSaldoService::cancelPending($item) ? "Cancel Requested" : "Pending",
				"approval_stage" => LeaveSaldoService::cancelPending($item) ? "cancel" : "superior",
				"cancel_reason" => LeaveSaldoService::cancelPending($item) ? $item->cancel_request_reason : null,
				"employee_photo" => $this->file_exists_check($item->nik, 'employee_photo'),
				"image" => $item->image->pluck('image_path')->toArray(),
				"updated_at" => $item->updated_at?->format('Y-m-d H:i:s')

			];
		})->toArray();

		$trn_medical_all = TrnMedicalModel::with([
			'detail.expense',
			'image',
			'medical_type',
			'keluarga',
			'biodata'
		])->whereIn('nik', $nik)->get()->map(function ($item) {

			return [
				"id" => (string)$item->id,
				"request_date" => $item->created_at?->format('Y-m-d'),
				"nik" => $item->nik,
				"nama" => $item->biodata->nama,
				"activity_id" => null,
				"activity_name" => null,
				"start_date" => $item->start_date,
				"end_date" => $item->end_date,
				"deskripsi" => $item->deskripsi,
				"start_time" => null,
				"end_time" => null,
				"purpose" => null,
				"departure_city" => null,
				"arrival_city" => null,
				"id_keluarga" => isset($item->id_keluarga) ? (string)$item->id_keluarga : null,
				"nama_keluarga" => isset($item->keluarga) ? $item->keluarga->nama_keluarga : null,
				"id_medical_type" => (string)$item->kode_medical_type,
				"claim_type" => $item->medical_type->medical_type,
				"claim_amount" => $item->klaim_total_penyesuaian,
				"diagnosa" => $item->diagnosa,
				// Rawat inap: lama rawat dan biaya kamar per hari (klaim di atas hak kamar sudah diprorate di claim_amount)
				"hari" => $item->hari,
				"actual_biaya_kamar" => $item->actual_biaya_kamar,
				"type" => "medical",
				"employee_photo" => $this->file_exists_check($item->nik, 'employee_photo'),
				"image" => $item->image->pluck('image_path')->toArray(),
				"updated_at" => $item->updated_at?->format('Y-m-d H:i:s')
			];
		})->toArray();

		$shifts = new ShiftService();
		$trn_attendance = TrnAttendanceModel::whereIn('nik', $nik)->pendingSuperior()->get()->map(function ($item) use ($shifts) {
			return [
				"id" => (string)$item->id,
				"request_date" => $item->created_at?->format('Y-m-d'),
				"nik" => $item->nik,
				"nama" => $item->biodata->nama,
				"activity_id" => null,
				"activity_name" => null,
				"start_date" => $item->date,
				"end_date" => $item->date,
				"deskripsi" => $item->deskripsi,
				// jam yang diajukan ada di time_in / time_out (start_time / end_time tidak ada di trn_attendance, jadi selalu kosong)
				"start_time" => isset($item->time_in) ? substr((string)$item->time_in, 0, 5) : null,
				"end_time" => isset($item->time_out) ? substr((string)$item->time_out, 0, 5) : null,
				// shift hari itu dan terlambat / pulang awal terhadapnya, supaya atasan melihatnya sebelum approve
				...$shifts->timing((string)$item->nik, $item->date, $item->time_in, $item->time_out),
				"purpose" => null,
				"departure_city" => null,
				"arrival_city" => null,
				"id_keluarga" => null,
				"nama_keluarga" => null,
				"id_medical_type" => null,
				"claim_type" => null,
				"claim_amount" => null,
				"diagnosa" => null,
				"type" => "attendance",
				// cancel = kehadiran sudah di-approve, karyawan meminta pembatalan (approve = kehadiran dibatalkan)
				"status" => LeaveSaldoService::cancelPending($item) ? "Cancel Requested" : "Pending",
				"approval_stage" => LeaveSaldoService::cancelPending($item) ? "cancel" : "superior",
				"cancel_reason" => LeaveSaldoService::cancelPending($item) ? $item->cancel_request_reason : null,
				"employee_photo" => $this->file_exists_check($item->nik, 'employee_photo'),
				"image" => [],
				"updated_at" => $item->updated_at?->format('Y-m-d H:i:s')
			];
		})->toArray();

		$shifts = $shifts ?? new ShiftService();
		$trn_attendance_all = TrnAttendanceModel::whereIn('nik', $nik)->get()->map(function ($item) use ($shifts) {
			return [
				"id" => (string)$item->id,
				"request_date" => $item->created_at?->format('Y-m-d'),
				"nik" => $item->nik,
				"nama" => $item->biodata->nama,
				"activity_id" => null,
				"activity_name" => null,
				"start_date" => $item->date,
				"end_date" => $item->date,
				"deskripsi" => $item->deskripsi,
				// jam yang diajukan ada di time_in / time_out (start_time / end_time tidak ada di trn_attendance, jadi selalu kosong)
				"start_time" => isset($item->time_in) ? substr((string)$item->time_in, 0, 5) : null,
				"end_time" => isset($item->time_out) ? substr((string)$item->time_out, 0, 5) : null,
				// shift hari itu dan terlambat / pulang awal terhadapnya, supaya atasan melihatnya sebelum approve
				...$shifts->timing((string)$item->nik, $item->date, $item->time_in, $item->time_out),
				"purpose" => null,
				"departure_city" => null,
				"arrival_city" => null,
				"id_keluarga" => isset($item->id_keluarga) ? (string)$item->id_keluarga : null,
				"nama_keluarga" => isset($item->keluarga) ? $item->keluarga->nama_keluarga : null,
				"id_medical_type" => (string)$item->kode_medical_type,
				"claim_type" => null,
				"claim_amount" => null,
				"diagnosa" => null,
				"type" => "attendance",
				"employee_photo" => $this->file_exists_check($item->nik, 'employee_photo'),
				"image" => [],
				"updated_at" => $item->updated_at?->format('Y-m-d H:i:s')
			];
		})->toArray();

		// Dinas new flow (trn_dinas_new): step 1 belongs to the stored approver_nik, not to the current superior chain
		$dinas_request_all = $this->dinas_request_mine($this->dinas_request_query(), $my_nik)->get();
		// Only the stored approver can act on a pending trip; a trip I approved earlier is history, not an open item
		$trn_dinas_request = $dinas_request_all->filter(fn($trip) => $trip->approver_nik === $my_nik && $trip->status === TrnDinasNewModel::STATUS_PENDING_SUPERIOR && !$trip->pending_cancellation)
			->map(fn($trip) => $this->dinas_request_row($trip))->values()->toArray();
		$trn_dinas_request_all = $dinas_request_all->map(fn($trip) => $this->dinas_request_row($trip))->values()->toArray();

        $dinas_cancellations = $this->dinas_cancellation_rows($my_nik);
        $trn_dinas_request_all = array_merge($trn_dinas_request_all, $dinas_cancellations);
        $trn_dinas_request = array_merge($trn_dinas_request, array_values(array_filter($dinas_cancellations, fn($row) => $row['status'] === 'pending')));

		$merge = array_merge($trn_cuti_all, $trn_izin_all, $trn_dinas_all, $trn_dinas_request_all, $trn_medical_all, $trn_attendance_all);
		usort($merge, function ($a, $b) {
			return strtotime($b['updated_at']) <=> strtotime($a['updated_at']);
		});

		$approval = array_merge($trn_cuti, $trn_izin, $trn_dinas, $trn_dinas_request, $trn_medical, $trn_attendance);
		usort($approval, function ($a, $b) {
			return strtotime($b["updated_at"]) <=> strtotime($a["updated_at"]);
		});

		$res["data"] = [
			"approval" => $approval,
			"recent_activity" => array_slice($merge, 0, 3)
		];
		$this->jsonTrue($res);
	}

    private function dinas_cancellation_rows(string $nik): array
    {
        return \App\Models\TrnDinasCancellationModel::where('approver_nik', $nik)
            ->with(['trip.employee', 'trip.activity', 'trip.route_type', 'trip.approvals', 'trip.destinations.origin_kota', 'trip.destinations.destination_kota'])
            ->orderByDesc('id')->get()->map(function ($request) {
                $denial = (new \App\Services\DinasCancellationService())->om_denial($request);

                return array_replace($this->dinas_request_row($request->trip), [
                    'id' => (string)$request->id,
                    'id_dinas' => $request->id_dinas,
                    'type' => 'dinas_cancellation',
                    'status' => $request->status,
                    'revision' => $request->revision,
                    'requested_by' => $request->requested_by,
                    'approver_nik' => $request->approver_nik,
                    'reason' => $request->requested_reason,
                    'decided_reason' => $request->decided_reason,
                    'om_denied_reason' => $denial?->decided_reason,
                    'updated_at' => $request->updated_at?->format('Y-m-d H:i:s'),
                    'timeline' => array_values(array_filter([
                        ['step' => 'cancellation_requested', 'by_nik' => $request->requested_by, 'at' => $request->requested_at, 'note' => $request->requested_reason],
                        // The manager approved an om_denied request; OM's "not available" is its own step.
                        $request->decided_at ? ['step' => 'cancellation_'.($request->status === 'om_denied' ? 'approved' : $request->status), 'by_nik' => $request->decided_by, 'at' => $request->decided_at, 'note' => $request->decided_reason] : null,
                        $denial ? ['step' => 'cancellation_om_denied', 'by_nik' => $denial->decided_by, 'at' => $denial->decided_at, 'note' => $denial->decided_reason] : null,
                    ])),
                ]);
            })->all();
    }

	private function dinas_request_query()
	{
		return TrnDinasNewModel::with(['pending_cancellation', 'employee', 'activity', 'route_type', 'approvals', 'destinations.origin_kota', 'destinations.destination_kota']);
	}

	// Trips I am the stored approver of, or decided as a superior before a re-approval moved approver_nik to someone else.
	// OM decisions are left out so an OM user does not get every approved trip in their own history, and so are automatic
	// approvals (a golden ticket logs the requester as the "superior").
	protected function dinas_request_mine(Builder $query, string $nik): Builder
	{
		return $query->where(fn(Builder $mine) => $mine->where('approver_nik', $nik)
			->orWhereHas('approvals', fn(Builder $log) => $log->where('created_by', $nik)->where('step', 'superior')
				->where(fn(Builder $manual) => $manual->where('is_auto', 0)->orWhereNull('is_auto'))));
	}

	// Pending / Approved / Rejected / Canceled, the same four values the old dinas rows use.
	private function dinas_request_basic_status(TrnDinasNewModel $trip): string
	{
		return match (true) {
			isset($trip->canceled_at) => "Canceled",
			isset($trip->rejected_at) => "Rejected",
			isset($trip->approved_final_at) => "Approved",
			default => "Pending",
		};
	}

	// One new-flow trip in the approval inbox shape (type dinas_request); trip_status is the trip's own status, revision counts
	// re-approval rounds. Cities are those of the live legs, in order.
	private function dinas_request_row(TrnDinasNewModel $trip): array
	{
		$legs = $trip->destinations->whereNull('canceled_at')->sortBy('seq')->values();

		return [
			"id" => (string)$trip->id,
			"request_date" => $trip->created_at?->format('Y-m-d'),
			"nik" => $trip->nik,
			"nama" => $trip->employee?->nama,
			"kode_activity" => (string)$trip->kode_activity,
			"activity_name" => $trip->activity?->nama,
			"start_date" => $trip->start_date,
			"end_date" => $trip->end_date,
			"deskripsi" => $trip->deskripsi,
			"start_time" => null,
			"end_time" => null,
			"purpose" => $trip->purpose,
			"departure_city" => $legs->map(fn($leg) => $leg->origin_kota?->nama)->toArray(),
			"arrival_city" => $legs->map(fn($leg) => $leg->destination_kota?->nama)->toArray(),
			"id_keluarga" => null,
			"nama_keluarga" => null,
			"id_medical_type" => null,
			"claim_type" => null,
			"claim_amount" => null,
			"diagnosa" => null,
			"type" => "dinas_request",
			"trip_status" => $trip->status,
			"revision" => $trip->revision,
			"requested_by" => $trip->created_by,
			"employee_photo" => $this->file_exists_check($trip->nik, 'employee_photo'),
			"image" => [],
			"updated_at" => $trip->updated_at ? Carbon::parse($trip->updated_at)->format("Y-m-d H:i:s") : null
		];
	}

	public function build_status_and_timeline($item, $type)
	{
		$approved_field = $type === 'medical' ? 'approved_superior_at' : 'approved_at';
		$rejected_field = $type === 'medical' ? 'rejected_superior_at' : 'rejected_at';

		$timeline = [];
		$status = 'sent';

		// 1. Timeline: Sent
		$timeline[] = [
			"step" => "sent",
			"by_nik" => $item->nik,
			"by_name" => $item->biodata->nama ?? "Unknown",
			"at" => $item->created_at?->format('Y-m-d H:i:s'),
			"note" => null
		];

		// 2. Timeline: Canceled
		if (!empty($item->canceled_at)) {
			$status = 'canceled';
			$timeline[] = [
				"step" => "canceled",
				"by_nik" => $item->canceled_by ?? null,
				"by_name" => $item->canceler->name ?? 'Unknown',
				"at" => Carbon::parse($item->canceled_at)->format('Y-m-d H:i:s'),
				"note" => $item->cancel_reason ?? null
			];
		} // 3. Timeline: Rejected Leader
		else if (!empty($item->{$rejected_field})) {
			$status = 'rejected';
			$timeline[] = [
				"step" => "rejected",
				"by_nik" => $item->rejected_by ?? null,
				"by_name" => $item->rejecter->name ?? 'Unknown',
				"at" => Carbon::parse($item->{$rejected_field})->format('Y-m-d H:i:s'),
				"note" => $item->reject_reason ?? null
			];
		} // 4. Timeline: Approved Leader
		else if (!empty($item->{$approved_field})) {
			$status = 'approved';
			$timeline[] = [
				"step" => "approved",
				"by_nik" => $item->approved_by ?? null,
				"by_name" => $item->approver->name ?? 'Unknown',
				"at" => Carbon::parse($item->{$approved_field})->format('Y-m-d H:i:s'),
				"note" => null
			];

			// Cuti dengan potong gaji: approval final oleh penyetuju potong gaji (tidak ditampilkan bila atasan yang sama)
			if ($type === 'cuti') {
				if (empty($item->approved_final_at)) {
					$status = 'approved_leader';
				} else if ($item->approved_final_by != $item->approved_by) {
					$timeline[] = [
						"step" => "approved_final",
						"by_nik" => $item->approved_final_by,
						"by_name" => $item->final_approver->nama ?? 'Unknown',
						"at" => Carbon::parse($item->approved_final_at)->format('Y-m-d H:i:s'),
						"note" => null
					];
				}
			}

			// Timeline 5: Status HR
			if (!empty($item->approved_hr_at) || !empty($item->approved_hrd_at)) {
				$status = 'approved_hr';
				$hr_app_date = $item->approved_hr_at ?? $item->approved_hrd_at;
				$timeline[] = [
					"step" => "approved_hr",
					"by_nik" => null,
					"by_name" => "HR",
					"at" => Carbon::parse($hr_app_date)->format('Y-m-d H:i:s'),
					"note" => $item->hr_note ?? null
				];
			} elseif (!empty($item->rejected_hr_at) || !empty($item->rejected_hrd_at)) {
				$status = 'rejected_hr';
				$hr_rej_date = $item->rejected_hr_at ?? $item->rejected_hrd_at;
				$timeline[] = [
					"step" => "rejected_hr",
					"by_nik" => null,
					"by_name" => "HR",
					"at" => Carbon::parse($hr_rej_date)->format('Y-m-d H:i:s'),
					"note" => $item->hr_reject_reason ?? null
				];
			}
		}

		return [
			'status' => $status,
			'timeline' => $timeline
		];
	}

	public function get_trn_approval_history(Request $request)
	{
		$nik = array_column($this->get_approval_bawahan($request), 'nik');
		$my_nik = (string)$this->getNik($request->bearerToken());
		$input = $request->all();

		$types = isset($input['type']) && is_string($input['type'])
			? str(strtolower($input['type']))->explode(',')->map(fn($t) => trim($t))->toArray()
			: [];

		$page = (int)$request->input('page', 1);
		$per_page = (int)$request->input('per_page', 20);

		$all_history = collect();

		// 1. MODULE CUTI
		if (empty($types) || in_array('cuti', $types)) {
			$cuti = TrnCutiModel::with([
				'cuti_detail.activity',
				'cuti_image',
				'biodata.riwayat_posisi.trn_posisi.posisi',
				'approver',
				'final_approver',
				'canceler',
				'rejecter'
			])->where(function ($query) use ($nik, $my_nik) {
				// bawahan saya, atau cuti potong gaji yang saya putuskan sebagai penyetuju final
				$query->whereIn('nik', $nik)->orWhere('approved_final_by', $my_nik)->orWhere('rejected_by', $my_nik);
			})
				->where(function ($query) {
					$query->whereNotNull('approved_at')
						->orWhereNotNull('rejected_at')
						->orWhereNotNull('canceled_at');
				})
				->get()
				->map(function ($item) {
					$date = $item->cuti_detail->pluck('date');
					$activity_names = array_unique($item->cuti_detail->pluck('activity.nama')->toArray());
					$st_timeline = $this->build_status_and_timeline($item, 'cuti');

					return [
						'id' => (string)$item->id,
						'kode_activity' => (string)($item->cuti_detail->first()->activity->kode ?? null),
						'type' => 'cuti',
						'nik' => $item->nik,
						'nama' => $item->biodata?->nama,
						'jabatan' => $item->biodata?->riwayat_posisi?->trn_posisi?->posisi?->nama ?? "Unknown",
						'employee_photo' => $this->file_exists_check($item->nik, 'employee_photo'),
						'activity_name' => implode(', ', $activity_names),
						'request_date' => $item->created_at?->format('Y-m-d H:i:s'),
						'start_date' => $date->min() ? Carbon::parse($date->min())->format('Y-m-d') : null,
						'end_date' => $date->max() ? Carbon::parse($date->max())->format('Y-m-d') : null,
						'start_time' => null,
						'end_time' => null,
						'deskripsi' => $item->reason,
						'purpose' => null,
						'departure_city' => null,
						'arrival_city' => null,
						'nama_keluarga' => null,
						'claim_type' => null,
						'claim_amount' => null,
						'diagnosa' => null,
						'image' => $item->cuti_image->pluck('image_path')->toArray(),
						'updated_at' => $item->updated_at?->format("Y-m-d H:i:s"),
						'status' => $st_timeline['status'],
						'timeline' => $st_timeline['timeline']
					];
				});
			$all_history = $all_history->concat($cuti->toArray());
		}

		// 2. MODULE IZIN
		if (empty($types) || in_array('izin', $types)) {
			$izin = TrnIzinModel::with([
				'izin_detail.activity',
				'izin_image',
				'biodata.riwayat_posisi.trn_posisi.posisi',
				'approver',
				'canceler',
				'rejecter'
			])->whereIn('nik', $nik)
				->where(function ($query) {
					$query->whereNotNull('approved_at')
						->orWhereNotNull('rejected_at')
						->orWhereNotNull('canceled_at');
				})
				->get()
				->map(function ($item) {
					$date = $item->izin_detail->pluck('date');
					$start_time = $item->izin_detail->pluck('start_time');
					$end_time = $item->izin_detail->pluck('end_time');
					$activity_names = array_unique($item->izin_detail->pluck('activity.nama')->toArray());
					$st_timeline = $this->build_status_and_timeline($item, 'izin');

					return [
						'id' => (string)$item->id,
						'kode_activity' => (string)($item->izin_detail->first()->activity->kode ?? null),
						'type' => 'izin',
						'nik' => $item->nik,
						'nama' => $item->biodata?->nama,
						'jabatan' => $item->biodata?->riwayat_posisi?->trn_posisi?->posisi?->nama ?? "Unknown",
						'employee_photo' => $this->file_exists_check($item->nik, 'employee_photo'),
						'activity_name' => implode(', ', $activity_names),
						'request_date' => $item->created_at?->format('Y-m-d H:i:s'),
						'start_date' => $date->min() ? Carbon::parse($date->min())->format('Y-m-d') : null,
						'end_date' => $date->max() ? Carbon::parse($date->max())->format('Y-m-d') : null,
						'start_time' => optional($start_time->filter()->min(fn($d) => Carbon::parse($d)))->format('H:i:s'),
						'end_time' => optional($end_time->filter()->min(fn($d) => Carbon::parse($d)))->format('H:i:s'),
						'deskripsi' => $item->reason,
						'purpose' => null,
						'departure_city' => null,
						'arrival_city' => null,
						'nama_keluarga' => null,
						'claim_type' => null,
						'claim_amount' => null,
						'diagnosa' => null,
						'image' => $item->izin_image->pluck('image_path')->toArray(),
						'updated_at' => $item->updated_at?->format("Y-m-d H:i:s"),
						'status' => $st_timeline['status'],
						'timeline' => $st_timeline['timeline']
					];
				});
			$all_history = $all_history->concat($izin->toArray());
		}

		// 3. MODULE DINAS
		if (empty($types) || in_array('dinas', $types)) {
			$dinas = TrnDinasModel::with([
				'activity',
				'transport.arrival',
				'transport.departure',
				'biodata.riwayat_posisi.trn_posisi.posisi',
				'approver',
				'canceler',
				'rejecter'
			])->whereIn('nik', $nik)
				->where(function ($query) {
					$query->whereNotNull('approved_at')
						->orWhereNotNull('rejected_at')
						->orWhereNotNull('canceled_at');
				})
				->get()
				->map(function ($item) {
					$arrival = isset($item->transport) ? $item->transport->pluck('arrival.nama')->toArray() : null;
					$departure = isset($item->transport) ? $item->transport->pluck('departure.nama')->toArray() : null;
					$st_timeline = $this->build_status_and_timeline($item, 'dinas');

					return [
						'id' => (string)$item->id,
						'kode_activity' => (string)$item->kode_activity,
						'type' => 'dinas',
						'nik' => $item->nik,
						'nama' => $item->biodata?->nama,
						'jabatan' => $item->biodata?->riwayat_posisi?->trn_posisi?->posisi?->nama ?? "Unknown",
						'employee_photo' => $this->file_exists_check($item->nik, 'employee_photo'),
						'activity_name' => $item->activity->nama ?? null,
						'request_date' => $item->created_at?->format('Y-m-d H:i:s'),
						'start_date' => $item->start_date,
						'end_date' => $item->end_date,
						'start_time' => null,
						'end_time' => null,
						'deskripsi' => $item->deskripsi,
						'purpose' => $item->tujuan_dinas,
						'departure_city' => $departure,
						'arrival_city' => $arrival,
						'nama_keluarga' => null,
						'claim_type' => null,
						'claim_amount' => null,
						'diagnosa' => null,
						'image' => [],
						'updated_at' => $item->updated_at?->format("Y-m-d H:i:s"),
						'status' => $st_timeline['status'],
						'timeline' => $st_timeline['timeline']
					];
				});
			$all_history = $all_history->concat($dinas->toArray());
		}

		// 3b. MODULE DINAS NEW FLOW: trips I am the step-1 approver of, or decided as a superior, once decided at some step or canceled
		if (empty($types) || in_array('dinas_request', $types)) {
			$dinas_request = $this->dinas_request_mine($this->dinas_request_query()->with('employee.riwayat_posisi.trn_posisi.posisi'), $my_nik)
				->where(fn($query) => $query->whereHas('approvals')->orWhereNotNull('rejected_at')->orWhereNotNull('canceled_at'))
				->get()
				->map(function ($trip) {
					$names = $this->names_by($trip->approvals->concat([$trip]), ['created_by', 'canceled_by']);
					$timeline = collect([[
						"step" => "sent",
						"by_nik" => $trip->created_by,
						"by_name" => $names[$trip->created_by] ?? "Unknown",
						"at" => $trip->created_at?->format('Y-m-d H:i:s'),
						"note" => null,
						"revision" => 1
					]])->concat($trip->approvals->map(fn($a) => [
						// superior_approved, superior_rejected, om_approved, om_rejected
						"step" => $a->step . "_" . $a->action,
						"by_nik" => $a->created_by,
						"by_name" => $names[$a->created_by] ?? "Unknown",
						"at" => $a->created_at?->format('Y-m-d H:i:s'),
						"note" => $a->reason,
						"revision" => $a->revision
					]));
					if ($trip->canceled_at) {
						$timeline->push([
							"step" => "canceled",
							"by_nik" => $trip->canceled_by,
							"by_name" => $names[$trip->canceled_by] ?? "Unknown",
							"at" => Carbon::parse($trip->canceled_at)->format('Y-m-d H:i:s'),
							"note" => $trip->canceled_reason,
							"revision" => $trip->revision
						]);
					}

					return $this->dinas_request_row($trip) + [
						'jabatan' => $trip->employee?->riwayat_posisi?->trn_posisi?->posisi?->nama ?? "Unknown",
						'status' => match ($trip->status) {
							TrnDinasNewModel::STATUS_CANCELED => 'canceled',
							TrnDinasNewModel::STATUS_REJECTED => 'rejected',
							TrnDinasNewModel::STATUS_PENDING_SUPERIOR => 'sent',
							TrnDinasNewModel::STATUS_PENDING_OM => 'approved_leader',
							default => 'approved',
						},
						'timeline' => $timeline->values()->toArray()
					];
				});
			$all_history = $all_history->concat($dinas_request->toArray());
		}

        if (empty($types) || in_array('dinas_cancellation', $types)) {
            $all_history = $all_history->concat($this->dinas_cancellation_rows($my_nik));
        }

		// 4. MODULE MEDICAL
		if (empty($types) || in_array('medical', $types)) {
			$medical = TrnMedicalModel::with([
				'detail.expense',
				'image',
				'medical_type',
				'keluarga',
				'biodata.riwayat_posisi.trn_posisi.posisi'
			])->whereIn('nik', $nik)
				->where(function ($query) {
					$query->whereNotNull('approved_superior_at')
						->orWhereNotNull('rejected_superior_at')
						->orWhereNotNull('rejected_hrd_at')
						->orWhereNotNull('canceled_at');
				})
				->get()
				->map(function ($item) {
					$st_timeline = $this->build_status_and_timeline($item, 'medical');

					return [
						'id' => (string)$item->id,
						'kode_activity' => (string)($item->kode_medical_type ?? null),
						'type' => 'medical',
						'nik' => $item->nik,
						'nama' => $item->biodata?->nama,
						'jabatan' => $item->biodata?->riwayat_posisi?->trn_posisi?->posisi?->nama ?? "Unknown",
						'employee_photo' => $this->file_exists_check($item->nik, 'employee_photo'),
						'activity_name' => $item->medical_type?->medical_type,
						'request_date' => $item->created_at?->format('Y-m-d H:i:s'),
						'start_date' => $item->start_date,
						'end_date' => $item->end_date,
						'start_time' => null,
						'end_time' => null,
						'deskripsi' => $item->deskripsi,
						'purpose' => null,
						'departure_city' => null,
						'arrival_city' => null,
						'nama_keluarga' => $item->keluarga?->nama_keluarga,
						'claim_type' => $item->medical_type?->medical_type,
						'claim_amount' => $item->klaim_total_penyesuaian,
						'diagnosa' => $item->diagnosa,
						'image' => $item->image->pluck('image_path')->toArray(),
						'updated_at' => $item->updated_at?->format("Y-m-d H:i:s"),
						'status' => $st_timeline['status'],
						'timeline' => $st_timeline['timeline']
					];
				});
			$all_history = $all_history->concat($medical->toArray());
		}

		// the title of each requester: alias of the node they hold, else the position name already set on the row
		$titles = PositionName::forNiks($all_history->pluck('nik')->all());
		$all_history = $all_history->map(function ($row) use ($titles) {
			if (isset($row['nik'], $titles[(string)$row['nik']]) && array_key_exists('jabatan', $row)) $row['jabatan'] = $titles[(string)$row['nik']];
			return $row;
		});

		$sorted_data = $all_history->sortByDesc('updated_at')->values();

		$total = $sorted_data->count();
		$offset = ($page - 1) * $per_page;
		$paginated_data = $sorted_data->slice($offset, $per_page)->values();

		return $this->jsonTrue([
			"data" => $paginated_data->toArray(),
			"meta" => [
				"page" => $page,
				"per_page" => $per_page,
				"total" => $total
			]
		]);
	}

	/**
	 * POST /approval/remind { type, id }: the owner of a pending request reminds the superior who can decide it, once per request
	 * per day (push, and the Approve / Reject email for cuti / izin / medical). The caller comes from the token. See ApprovalNudgeService.
	 */
	public function remind_superior(Request $request): void
	{
		$nik = (string)$this->getNik($request->bearerToken());

		$type = $request->input('type');
		$id = $request->input('id');
		if (!is_string($type)) {
			$this->jsonFalse(__('messages.approval_nudge.type_not_supported'), 422);
		}
		if (!is_string($id) && !is_int($id)) {
			$this->jsonFalse(__('messages.approval_nudge.not_found'), 404);
		}

		try {
			$result = app(ApprovalNudgeService::class)->nudge($type, (string)$id, $nik);
		} catch (ApprovalRefusal $refusal) {
			$this->jsonFalse($refusal->payload(), $refusal->status);
		}

		$this->jsonTrue(['message' => __('messages.approval_nudge.sent'), 'reminded' => $result['reminded']]);
	}

	public function trn_approved(Request $request)
	{
		$token = $request->bearerToken();
		$nik = $this->getNik($token);

		$input = $request->all();

        if (($input['type'] ?? '') === 'dinas_cancellation') {
            return (new DinasRequestLifecycleController())->approve_cancellation($request);
        }

		$trn = null;

		if ($input["type"] == "cuti") {
			$trn = TrnCutiModel::where("id", $input["id"])->first();
		} else if ($input["type"] == "izin") {
			$trn = TrnIzinModel::where("id", $input["id"])->first();
		} else if ($input["type"] == "dinas") {
			$trn = TrnDinasModel::where("id", $input["id"])->first();
		} else if ($input["type"] == "medical") {
			$trn = TrnMedicalModel::where("id", $input["id"])->first();
		} else if ($input["type"] == "attendance") {
			$trn = TrnAttendanceModel::where("id", $input["id"])->first();
		} else {
			$res["message"] = __('domain.type_not_found_fdba70');
			$this->jsonFalse($res);
		}

		if (!isset($trn)) {
			$res["message"] = __('domain.transaction_not_found_please_check_the_transaction_0c7720');
			$this->jsonFalse($res);
		}

		// Cuti / izin yang sudah di-approve dan diminta batal: approve = setujui pembatalannya
		if (in_array($input["type"], ["cuti", "izin", "medical", "attendance"]) && LeaveSaldoService::cancelPending($trn)) {
			$this->decide_cancel($input["type"], $trn, (string)$nik, true);
		}

		$this->guard_decision($input["type"], $trn, (string)$nik);

		// Koreksi kehadiran tidak boleh disetujui kalau gaji bulan tanggal itu sudah diposting
		if ($input["type"] == "attendance") {
			if ((new AttendanceCorrectionService())->isPosted((string)$trn->nik, Carbon::parse($trn->date))) {
				$res["message"] = __('domain.attendance_correction_cannot_be_approved_payroll_posted');
				$this->jsonFalse($res);
			}
		}

		if ($input["type"] == "cuti") {
			$this->approve_cuti($trn, (string)$nik);
		}

		try {
			DB::beginTransaction();

			if ($input["type"] == "izin") {
				app(LeaveApprovalService::class)->approve_izin($trn, (string)$nik, isset($input["kode_activity"]) ? (string)$input["kode_activity"] : null);
			}

			if (isset($input["kode_activity"])) {
				if ($input["type"] == "dinas") {
					$period = CarbonPeriod::create($trn->start_date, $trn->end_date);

					$date = collect(iterator_to_array($period))->map(fn(Carbon $date) => $date->format('Y-m-d'))->toArray();

					foreach ($date as $d) {
						$new = false;
						$trn_activity = TrnActivityModel::with('activity')->where('nik', $trn->nik)->where('date', $d)->first();

						if (isset($trn_activity) && $trn_activity->activity->kategori == "cuti") {
							continue;
						}

						if (!isset($trn_activity)) {
							$new = true;
							$trn_activity = new TrnActivityModel();
						}

						$trn_activity->nik = $trn->nik;
						$trn_activity->kode_activity = $input["kode_activity"];
						$trn_activity->date = $d;
						if ($new) {
							$trn_activity->created_at = Carbon::now();
							$trn_activity->created_by = $nik;
						}
						$trn_activity->updated_at = Carbon::now();
						$trn_activity->updated_by = $nik;
						$trn_activity->save();
					}
				}
			}

			if ($input["type"] == "medical" || $input["type"] == "attendance") {
				if ($input["type"] == "medical") {
					app(MedicalApprovalService::class)->approve($trn, (string)$nik);
				} else {
					$trn->approved_superior_at = Carbon::now();
					$trn->approved_superior_by = $nik;
					$trn->updated_at = Carbon::now();
					$trn->updated_by = $nik;
					$trn->save();
				}

				if ($input["type"] == "attendance") {
					// Hadir, atau Terlambat bila jam masuk lewat dari shift yang berlaku di tanggal itu
					$day_shift = (new ShiftService())->day((string)$trn->nik, $trn->date);
					$late = ShiftService::lateness($day_shift, $trn->time_in, $trn->time_out)['late'] > 0;
					$activity = ($late ? ActivityModel::where('is_late', 1)->first() : null) ?? ActivityModel::where('is_present', 1)->first();
					// Kehadiran milik pemohon ($trn->nik), bukan atasan yang approve ($nik)
					$trn_activity = TrnActivityModel::with('activity')->where('date', $trn->date)->where('nik', $trn->nik)->first();
					if (!isset($trn_activity)) {
						$trn_activity = new TrnActivityModel();
						$trn_activity->kode_activity = $activity->kode;
						$trn_activity->nik = $trn->nik;
						$trn_activity->date = $trn->date;
						$trn_activity->created_at = Carbon::now();
						$trn_activity->created_by = $nik;
					}

					if (isset($trn_activity) && $trn_activity->activity->kategori == "kehadiran") {
						$trn_activity->kode_activity = $activity->kode;
					}

					$trn_activity->time_in = $trn->time_in;
					$trn_activity->time_out = $trn->time_out;
					$trn_activity->updated_at = Carbon::now();
					$trn_activity->updated_by = $nik;
					$trn_activity->save();
				}
			} else if ($input["type"] != "izin") {
				$trn->approved_at = Carbon::now();
				$trn->approved_by = $nik;
				$trn->updated_at = Carbon::now();
				$trn->updated_by = $nik;
				$trn->save();
			}

			DB::commit();
		} catch (Exception $e) {
			DB::rollBack();
			$res["message"] = __('domain.error_approved_transaction_4dd038');
			$this->jsonFalse($res);
		}

		app(TransactionNotificationService::class)->approved($input["type"], $trn, (string)$nik);

		$res["message"] = __('domain.value_successfully_approved_c32aa0', ['arg1' => (self::TRN_LABELS[$input["type"]])]);
		$this->jsonTrue($res);
	}

	/**
	 * Approval cuti berurutan: atasan (approved_at/by), lalu untuk pengajuan berisi hari potong gaji penyetuju di
	 * mst_approval_cuti_potong_gaji (approved_final_at/by). Tanpa potong gaji, atau bila atasan itu sendiri penyetujunya,
	 * approval final langsung terisi bersama approval atasan. trn_activity baru ditulis saat approval final.
	 */
	private function approve_cuti(TrnCutiModel $trn, string $nik)
	{
		try {
			$plan = app(RequestDecisionService::class)->cuti_plan($trn, $nik);
		} catch (ApprovalRefusal $refusal) {
			$this->jsonFalse($refusal->payload(), $refusal->status);
		}
		$final = $plan["final"];
		$final_approver = $plan["final_approver"];

		try {
			DB::beginTransaction();

			app(LeaveApprovalService::class)->approve_cuti($trn, $nik, $final);

			DB::commit();
		} catch (Exception $e) {
			DB::rollBack();
			$res["message"] = __('domain.error_approved_transaction_4dd038');
			$this->jsonFalse($res);
		}

		if ($final) {
			app(TransactionNotificationService::class)->approved("cuti", $trn, $nik);
		} else {
			app(TransactionNotificationService::class)->approvedBySuperior("cuti", $trn, $nik, $final_approver);
			(new ApprovalEmailService())->send_cuti_final((string)$trn->id);		}

		$res["message"] = $final ? __('domain.value_successfully_approved_c32aa0', ['arg1' => (self::TRN_LABELS["cuti"])]) : __('domain.leave_has_been_approved_waiting_for_unpaid_leave_approval_09c854');
		$this->jsonTrue($res);
	}

	/** [nik] atasan langsung pemilik [trn] (mst_biodata.nik_superior_01 / _02). */
	private function is_superior_of($trn, string $nik): bool
	{
		return app(RequestDecisionService::class)->is_superior_of($trn, $nik);
	}

	/**
	 * Cek sebelum trn_approved / trn_rejected (selain permintaan pembatalan, lihat decide_cancel):
	 * - siapa: atasan karyawan; cuti tahap final (hari potong gaji, sudah disetujui atasan) hanya penyetuju potong gaji
	 * - status: pengajuan yang sudah dibatalkan / ditolak / diputuskan di tahap ini tidak bisa diputuskan lagi
	 * Tahap HR medical / attendance tidak lewat endpoint ini.
	 */
	private function guard_decision(string $type, $trn, string $nik)
	{
		$refusal = app(RequestDecisionService::class)->refusal($type, $trn, $nik);
		if ($refusal !== null) {
			$this->jsonFalse($refusal->payload(), $refusal->status);
		}
	}

	/**
	 * Keputusan atasan atas permintaan pembatalan cuti / izin yang sudah di-approve. Hanya atasan karyawan
	 * (nik_superior_01 / _02). Approve: canceled_* terisi (saldo kembali karena dihitung dari pengajuan yang tidak
	 * dibatalkan) dan trn_activity di tanggal itu dihapus. Reject: cancel_rejected_*, cuti / izin tetap berlaku.
	 * Cuti yang sudah dimulai tidak bisa disetujui pembatalannya (Realized), hanya bisa ditolak.
	 */
	private function decide_cancel(string $type, $trn, string $nik, bool $approve, ?string $reason = null)
	{
		try {
			$res["message"] = match ($type) {
				"medical" => app(MedicalCancellationService::class)->decide($trn, $nik, $approve, $reason),
				"attendance" => app(AttendanceCancellationService::class)->decide($trn, $nik, $approve, $reason),
				default => app(LeaveCancellationService::class)->decide($type, $trn, $nik, $approve, $reason),
			};
		} catch (ApprovalRefusal $refusal) {
			$this->jsonFalse($refusal->payload(), $refusal->status);
		}

		$this->jsonTrue($res);
	}

	public function trn_rejected(Request $request)
	{
		$nik = $this->getNik(request()->bearerToken());

		$input = $request->all();

        if (($input['type'] ?? '') === 'dinas_cancellation') {
            return (new DinasRequestLifecycleController())->reject_cancellation($request);
        }

		$trn = null;

		if ($input["type"] == "cuti") {
			$trn = TrnCutiModel::where("id", $input["id"])->first();
		} else if ($input["type"] == "izin") {
			$trn = TrnIzinModel::where("id", $input["id"])->first();
		} else if ($input["type"] == "dinas") {
			$trn = TrnDinasModel::where("id", $input["id"])->first();
		} else if ($input["type"] == "medical") {
			$trn = TrnMedicalModel::where("id", $input["id"])->first();
		} else if ($input["type"] == "attendance") {
			$trn = TrnAttendanceModel::where("id", $input["id"])->first();
		} else {
			$res["message"] = __('domain.type_not_found_fdba70');
			$this->jsonFalse($res);
		}

		if (!isset($trn)) {
			$res["message"] = __('domain.transaction_not_found_please_check_the_transaction_0c7720');
			$this->jsonFalse($res);
		}

		// Cuti / izin yang sudah di-approve dan diminta batal: reject = pembatalan ditolak, cuti / izin tetap berlaku
		if (in_array($input["type"], ["cuti", "izin", "medical", "attendance"]) && LeaveSaldoService::cancelPending($trn)) {
			$this->decide_cancel($input["type"], $trn, (string)$nik, false, $input["reason"] ?? null);
		}

		$this->guard_decision($input["type"], $trn, (string)$nik);

		if ($input["type"] == "medical") {
			try {
				DB::beginTransaction();

				## Saldo medical dikembalikan dan last_claim (Frame / Lens) dihapus di dalam reject()
				app(MedicalApprovalService::class)->reject($trn, (string)$nik, $input["reason"]);

				DB::commit();
			} catch (Exception $e) {
				DB::rollBack();
				$res["message"] = __('domain.error_rejected_transaction_951b29');
				$this->jsonFalse($res);
			}
		} else if ($input["type"] == "attendance") {
			$trn->rejected_superior_at = Carbon::now();
			$trn->rejected_superior_by = $nik;
			$trn->rejected_superior_reason = $input["reason"];
			$trn->updated_at = Carbon::now();
			$trn->updated_by = $nik;
			$trn->save();
		} else if ($input["type"] == "dinas") {
			$trn->rejected_at = Carbon::now();
			$trn->rejected_by = $nik;
			$trn->rejected_reason = $input["reason"];
			$trn->updated_at = Carbon::now();
			$trn->updated_by = $nik;
			$trn->save();

			$transport = TrnTransportModel::where('id_dinas', $trn->id)->get();
			foreach ($transport as $t) {
				$t->rejected_at = Carbon::now();
				$t->rejected_by = $nik;
				$t->rejected_reason = $input["reason"];
				$t->save();
			}

			$akomodasi = TrnAkomodasiModel::where('id_dinas', $trn->id)->get();
			foreach ($akomodasi as $a) {
				$a->rejected_at = Carbon::now();
				$a->rejected_by = $nik;
				$a->rejected_reason = $input["reason"];
				$a->save();
			}
		} else {
			app(LeaveApprovalService::class)->reject($trn, (string)$nik, $input["reason"]);
		}

		app(TransactionNotificationService::class)->rejected($input["type"], $trn, (string)$nik, $input["reason"] ?? null);

		$res["message"] = __('domain.value_successfully_rejected_bfe25f', ['arg1' => (self::TRN_LABELS[$input["type"]])]);
		$this->jsonTrue($res);
	}

	public function get_file(Request $request)
	{
		$input = $request->all();
		$filePath = isset($input['file_path']) ? (string) $input['file_path'] : '';
		if (!$filePath) $this->jsonFalse(__('domain.file_path_kosong_a9ee52'));
		$realPath = $this->resolve_storage_file($filePath);
		if (!$realPath) $this->jsonFalse(__('domain.file_on_path_value_tidak_terdaftar_bf8d57', ['arg1' => ($filePath)]));

		$base64File = $this->base64Image($realPath);
		$res['data'] = $base64File;
		$this->jsonTrue($res);
	}

	public function dashboard(Request $request)
	{
		$token = $request->bearerToken();
		$nik = $this->getNik($token);

		$biodata = BiodataModel::with([
			'riwayat_detail_perusahaan.detail_perusahaan.lokasi.tipe_lokasi',
			'riwayat_posisi.trn_posisi.trn_department.lokasi',
			'riwayat_tingkat_jabatan',
			'riwayat_tipe_karyawan'
		])->where('nik', $nik)->first();

		$shifts = new ShiftService(); // shift yang berlaku per tanggal (riwayat trn_shift)
		if (!$shifts->has_shift((string)$nik)) {
			$res["message"] = __('domain.shift_not_found_please_contact_hris_c57526');
			$this->jsonFalse($res);
		}

		$today_date = Carbon::now();
		$first_date = Carbon::now()->startOfMonth();
		$last_date = Carbon::now()->endOfMonth();

		$trn_hari_libur = TrnHariLiburModel::whereYear('date', $today_date->year)->get();
		// Cuti bersama yang tidak memotong cuti dihitung sebagai hari libur karyawan ini (kecuali dia di-exception)
		foreach (app(MassLeaveService::class)->forNik((string)$nik, $today_date->copy()->startOfYear()->format('Y-m-d'), $today_date->copy()->endOfYear()->format('Y-m-d')) as $mass_date => $mass_name) {
			$trn_hari_libur->push((object)["date" => $mass_date, "deskripsi" => $mass_name]);
		}
		$trn_activity = TrnActivityModel::with('activity')->where('nik', $nik)->whereMonth('date', Carbon::now()->month)->whereYear('date', Carbon::now()->year)->get();

		$temp_date = $first_date->copy();

		$work_day = 0;
		$present = 0;
		$late = 0;
		$absent = 0;
		$leave = 0;

		$trn_cuti_all = TrnCutiModel::with([
			'cuti_detail.activity',
			'cuti_image',
			'biodata'
		])->where('nik', $nik)->get()->map(function ($item) {

			$status = LeaveSaldoService::status($item);

			$date = $item->cuti_detail->pluck('date');
			$activity_name = array_unique($item->cuti_detail->pluck('activity.nama')->toArray());
			$act_name = null;
			$kode_act = null;

			foreach ($activity_name as $name) {
				if (!isset($act_name)) {
					$act_name = $name;
				} else {
					$act_name = $act_name . ", " . $name;
				}
			}

			$kode_activity = $item->cuti_detail->pluck('activity.kode')->toArray();

			foreach ($kode_activity as $kode) {
				$kode_act = $kode;
			}

			return [
				"id" => (string)$item->id,
				"request_date" => $item->created_at?->format('Y-m-d'),
				"nik" => $item->nik,
				"nama" => $item->biodata->nama,
				"kode_activity" => (string)$kode_act,
				"activity_name" => $act_name,
				"start_date" => Carbon::parse($date->min(fn($d) => Carbon::parse($d)))->format('Y-m-d'),
				"end_date" => Carbon::parse($date->max(fn($d) => Carbon::parse($d)))->format('Y-m-d'),
				"deskripsi" => $item->reason,
				"start_time" => null,
				"end_time" => null,
				"purpose" => null,
				"departure_city" => null,
				"arrival_city" => null,
				"id_keluarga" => null,
				"nama_keluarga" => null,
				"id_medical_type" => null,
				"claim_type" => null,
				"claim_amount" => null,
				"diagnosa" => null,
				"type" => "cuti",
				"status" => $status,
				"image" => $item->cuti_image->pluck('image_path')->toArray(),
				"updated_at" => $item->updated_at?->format("Y-m-d H:i:s")
			];

		})->toArray();

		$trn_izin_all = TrnIzinModel::with([
			'izin_detail.activity',
			'izin_image',
			'biodata'
		])->where('nik', $nik)->get()->map(function ($item) {

			$status = "Pending";

			if (isset($item->canceled_at)) {
				$status = "Canceled";
			} else if (isset($item->rejected_at)) {
				$status = "Rejected";
			} else if (isset($item->approved_at)) {
				$status = "Approved";
			}

			$date = $item->izin_detail->pluck('date');
			$start_time = $item->izin_detail->pluck('start_time');
			$end_time = $item->izin_detail->pluck('end_time');
			$activity_name = array_unique($item->izin_detail->pluck('activity.nama')->toArray());
			$act_name = null;
			$kode_act = null;

			$format_start = optional(
				$start_time->filter()->min(fn($d) => Carbon::parse($d))
			)->format('H:i:s');

			$format_end = optional(
				$end_time->filter()->min(fn($d) => Carbon::parse($d))
			)->format('H:i:s');

			foreach ($activity_name as $name) {
				if (!isset($act_name)) {
					$act_name = $name;
				} else {
					$act_name = $act_name . ", " . $name;
				}
			}

			$kode_activity = $item->izin_detail->pluck('activity.kode')->toArray();

			foreach ($kode_activity as $kode) {
				$kode_act = $kode;
			}

			return [
				"id" => (string)$item->id,
				"request_date" => $item->created_at?->format('Y-m-d'),
				"nik" => $item->nik,
				"nama" => $item->biodata->nama,
				"kode_activity" => (string)$kode_act,
				"activity_name" => $act_name,
				"start_date" => Carbon::parse($date->min(fn($d) => Carbon::parse($d)))->format('Y-m-d'),
				"end_date" => Carbon::parse($date->max(fn($d) => Carbon::parse($d)))->format('Y-m-d'),
				"deskripsi" => $item->reason,
				"start_time" => $format_start,
				"end_time" => $format_end,
				"purpose" => null,
				"departure_city" => null,
				"arrival_city" => null,
				"id_keluarga" => null,
				"nama_keluarga" => null,
				"id_medical_type" => null,
				"claim_type" => null,
				"claim_amount" => null,
				"diagnosa" => null,
				"type" => "izin",
				"status" => $status,
				"image" => $item->izin_image->pluck('image_path')->toArray(),
				"updated_at" => $item->updated_at?->format("Y-m-d H:i:s")
			];

		})->toArray();

		$trn_dinas_all = TrnDinasModel::with([
			'activity',
			'transport.arrival',
			'biodata'
		])->with('activity')->where('nik', $nik)->get()->map(function ($item) {

			$status = "Pending";

			if (isset($item->canceled_at)) {
				$status = "Canceled";
			} else if (isset($item->rejected_at)) {
				$status = "Rejected";
			} else if (isset($item->approved_at)) {
				$status = "Approved";
			}

			return [
				"id" => (string)$item->id,
				"request_date" => $item->created_at?->format('Y-m-d'),
				"nik" => $item->nik,
				"nama" => $item->biodata->nama,
				"kode_activity" => (string)$item->kode_activity,
				"activity_name" => $item->activity->nama,
				"start_date" => $item->start_date,
				"end_date" => $item->end_date,
				"deskripsi" => $item->deskripsi,
				"start_time" => null,
				"end_time" => null,
				"purpose" => $item->tujuan_dinas,
				"departure_city" => count($item->transport) > 0 ? $item->transport[0]->departure->nama : null,
				"arrival_city" => count($item->transport) > 0 ? $item->transport[0]->arrival->nama : null,
				"id_keluarga" => null,
				"nama_keluarga" => null,
				"id_medical_type" => null,
				"claim_type" => null,
				"claim_amount" => null,
				"diagnosa" => null,
				"type" => "dinas",
				"status" => $status,
				"updated_at" => $item->updated_at?->format('Y-m-d H:i:s')
			];

		})->toArray();

		// Trip alur baru milik karyawan ini (juga yang dibuat atasannya), sama bentuknya, type dinas_request
		$trn_dinas_all = array_merge($trn_dinas_all, $this->dinas_request_query()->where('nik', $nik)->get()
			->map(fn($trip) => $this->dinas_request_row($trip) + ["status" => $this->dinas_request_basic_status($trip)])->values()->toArray());

		$trn_medical_all = TrnMedicalModel::with([
			'detail.expense',
			'image',
			'medical_type',
			'keluarga',
			'biodata'
		])->where('nik', $nik)->get()->map(function ($item) {

			$status = "Pending";

			if (isset($item->canceled_at)) {
				$status = "Canceled";
			} else if (isset($item->rejected_hrd_at)) {
				$status = "Rejected by HR";
			} else if (isset($item->rejected_superior_at)) {
				$status = "Rejected";
			} else if (isset($item->approved_hrd_at)) {
				$status = "Approved by HR";
			} else if (isset($item->approved_superior_at)) {
				$status = "Approved";
			}

			return [
				"id" => (string)$item->id,
				"request_date" => $item->created_at?->format('Y-m-d'),
				"nik" => $item->nik,
				"nama" => $item->biodata->nama,
				"kode_activity" => null,
				"activity_name" => null,
				"start_date" => $item->start_date,
				"end_date" => $item->end_date,
				"deskripsi" => $item->deskripsi,
				"start_time" => null,
				"end_time" => null,
				"purpose" => null,
				"departure_city" => null,
				"arrival_city" => null,
				"id_keluarga" => isset($item->id_keluarga) ? (string)$item->id_keluarga : null,
				"nama_keluarga" => isset($item->keluarga) ? $item->keluarga->nama_keluarga : null,
				"id_medical_type" => (string)$item->kode_medical_type,
				"claim_type" => $item->medical_type->medical_type,
				"claim_amount" => $item->klaim_total_penyesuaian,
				"diagnosa" => $item->diagnosa,
				// Rawat inap: lama rawat dan biaya kamar per hari (klaim di atas hak kamar sudah diprorate di claim_amount)
				"hari" => $item->hari,
				"actual_biaya_kamar" => $item->actual_biaya_kamar,
				"type" => "medical",
				"status" => $status,
				"image" => $item->image->pluck('image_path')->toArray(),
				"updated_at" => $item->updated_at?->format('Y-m-d H:i:s')
			];
		})->toArray();

		while ($temp_date->lte($today_date)) {

			$temp_shift = $shifts->day((string)$nik, $temp_date);
			if (!isset($temp_shift)) {
				$temp_date->addDay(1);
				continue;
			}

			if (!isset($temp_shift->waktu_masuk) || !isset($temp_shift->waktu_keluar)) {
				$temp_date->addDay(1);
				continue;
			}

			$hari_libur = $trn_hari_libur->where('date', $temp_date->format('Y-m-d'))->first();
			if (isset($hari_libur)) {
				$temp_date->addDay(1);
				continue;
			}

			// cek transaksi juga disini

			$activity = $trn_activity->where('date', $temp_date->format('Y-m-d'))->first();
			if (!isset($activity)) {

				$cuti_result = array_filter($trn_cuti_all, function ($item) use ($temp_date) {

					$start = Carbon::parse($item['start_date']);
					$end = Carbon::parse($item['end_date']);
					$target = Carbon::parse($temp_date);

					return $target->gte($start) && $target->lte($end) && ($item["status"] != "Canceled" && $item["status"] != "Rejected");
				});

				$izin_result = array_filter($trn_izin_all, function ($item) use ($temp_date) {

					$start = Carbon::parse($item['start_date']);
					$end = Carbon::parse($item['end_date']);
					$target = Carbon::parse($temp_date);

					return $target->gte($start) && $target->lte($end) && ($item["status"] != "Canceled" && $item["status"] != "Rejected");
				});

				$dinas_result = array_filter($trn_dinas_all, function ($item) use ($temp_date) {

					$start = Carbon::parse($item['start_date']);
					$end = Carbon::parse($item['end_date']);
					$target = Carbon::parse($temp_date);

					return $target->gte($start) && $target->lte($end) && ($item["status"] != "Canceled" && $item["status"] != "Rejected");
				});

				if (count($cuti_result) > 0) {
					$leave += 1;
				} else if (count($izin_result) > 0) {
					$leave += 1;
				} else if (count($dinas_result) > 0) {
					$present += 1;
				} else {
					$absent += 1;
				}
			} else if ($activity->activity->kategori == "cuti") {
				$leave += 1;
			} else if ($activity->activity->is_late == 1) {
				$late += 1;
			} else if ($activity->activity->is_present == 1 || $activity->activity->kategori == "izin" || $activity->activity->kategori == "dinas") {
				$present += 1;
			} else {
				$absent += 1;
			}

			$work_day += 1;
			$temp_date->addDay(1);
		}

		// Sisa cuti: total semua plafon aktif dikurangi hutang cuti yang belum dilunasi, plus rincian per plafon
		$leave_saldo = app(LeaveSaldoService::class)->summary((string)$nik);

		// saldo semua tipe, juga yang sudah habis / sedang tidak bisa diklaim
		$medical_saldo = app(MedicalSaldoService::class)->balance($biodata);
		$medical_summary = function ($kode_format) use ($medical_saldo) {
			$item = $medical_saldo->first(fn($item) => $item["type"]->kode_format == $kode_format);
			if (!isset($item)) {
				return null;
			}

			return [
				"id" => $item["type"]->kode,
				"medical_type" => $item["type"]->medical_type,
				"kode_format" => $item["type"]->kode_format,
				"total_plafon" => $item["total_plafon"],
				"sisa_plafon" => $item["sisa_plafon"],
				"total_biaya" => $item["total_biaya"],
				"percent" => $item["total_plafon"] > 0 ? (int)bcdiv($item["sisa_plafon"] / $item["total_plafon"] * 100, 1, 0) : 0
			];
		};
		$medical_type_rj = $medical_summary("RJ");
		$medical_type_ri = $medical_summary("RI");

		$merge = array_merge($trn_cuti_all, $trn_izin_all, $trn_dinas_all, $trn_medical_all);
		usort($merge, function ($a, $b) {
			return strtotime($b['updated_at']) <=> strtotime($a['updated_at']);
		});

		// Today's attendance for the Home header: shift, check in/out, status, office location
		$today_str = $today_date->format('Y-m-d');
		$today_shift = $shifts->day((string)$nik, $today_date);
		$today_activity = $trn_activity->where('date', $today_str)->first();
		$on_today = function ($items) use ($today_str) {
			return count(array_filter($items, function ($item) use ($today_str) {
				return substr((string)$item['start_date'], 0, 10) <= $today_str && substr((string)$item['end_date'], 0, 10) >= $today_str
					&& $item["status"] != "Canceled" && $item["status"] != "Rejected";
			})) > 0;
		};

		// null = no record yet today (not checked in, shift not over)
		$today_status = null;
		if ($trn_hari_libur->where('date', $today_str)->first()) {
			$today_status = "holiday";
		} else if (!isset($today_shift->waktu_masuk) || !isset($today_shift->waktu_keluar)) {
			$today_status = "off";
		} else if (isset($today_activity->activity)) {
			$act = $today_activity->activity;
			if ($act->kategori == "cuti") {
				$today_status = "leave";
			} else if ($act->kategori == "dinas") {
				$today_status = "trip";
			} else if ($act->kategori == "izin") {
				$today_status = $act->is_izin_time == 1 && isset($today_activity->time_in) ? "present" : "leave";
			} else if ($act->is_late == 1) {
				$today_status = "late";
			} else if ($act->is_present == 1) {
				$today_status = "present";
			} else {
				$today_status = "absent";
			}
		} else if ($on_today($trn_cuti_all) || $on_today($trn_izin_all)) {
			$today_status = "leave";
		} else if ($on_today($trn_dinas_all)) {
			$today_status = "trip";
		}

		$mst_lokasi = $biodata->riwayat_detail_perusahaan?->detail_perusahaan?->lokasi;

		$res["data"] = [
			"today" => [
				"date" => $today_str,
				"status" => $today_status,
				"shift" => isset($today_shift->waktu_masuk) && isset($today_shift->waktu_keluar) ? [
					"start" => substr($today_shift->waktu_masuk, 0, 5),
					"end" => substr($today_shift->waktu_keluar, 0, 5)
				] : null,
				"check_in" => isset($today_activity->time_in) ? substr($today_activity->time_in, 0, 5) : null,
				"check_out" => isset($today_activity->time_out) ? substr($today_activity->time_out, 0, 5) : null,
				"location" => isset($mst_lokasi) ? trim($mst_lokasi->tipe_lokasi?->nama . " - " . $mst_lokasi->nama, " -") : null
			],
			"attendance" => [
				"work_days" => $work_day,
				"present" => $present,
				"late" => $late,
				"absent" => $absent,
				"leave" => $leave,
				"percent" => $work_day - $leave == 0 ? 0 : (int)bcdiv($present / ($work_day - $leave) * 100, 1, 0)
			],
			"leave" => [
				"remainder" => $leave_saldo["remainder"],
				"used" => $leave_saldo["used"],
				"pending" => $leave_saldo["pending"],
				"borrowed" => $leave_saldo["debt"],
				"borrow_left" => $leave_saldo["borrow_left"],
				"amount" => $leave_saldo["amount"],
				"percent" => $leave_saldo["amount"] > 0 ? (int)bcdiv(max($leave_saldo["remainder"], 0) / $leave_saldo["amount"] * 100, 1, 0) : 0,
				"periods" => $leave_saldo["periods"],
				// plafon 3 tahun terakhir termasuk yang sudah hangus, dengan pinjam cuti per periode
				"history" => app(LeaveSaldoService::class)->history((string)$nik)
			],
			"medical" => [
				"rawat_jalan" => $medical_type_rj,
				"rawat_inap" => $medical_type_ri
			],
			"recent_activity" => array_slice($merge, 0, 3)
		];

		$this->jsonTrue($res);
	}

	/**
	 * Semua pengajuan karyawan [nik] yang jatuh di [from]..[until] (Y-m-d), apa pun statusnya: [['date', 'type', 'deskripsi',
	 * 'status']]. Cuti / izin per hari detailnya, dinas / hotel per hari rentangnya, transport di tanggal berangkat, medical dan PTK
	 * di tanggal submit, koreksi absen di tanggalnya. Dipakai daily_activity dan monthly_activity supaya daftar dan titik sama.
	 */
	private function activity_items(string $nik, string $from, string $until): array
	{
		$items = [];
		$add = function ($date, string $type, $deskripsi, string $status) use (&$items, $from, $until) {
			$d = substr((string)$date, 0, 10);
			if ($d >= $from && $d <= $until) $items[] = ["date" => $d, "type" => $type, "deskripsi" => $deskripsi, "status" => $status];
		};
		$range = function ($start, $end, string $type, $deskripsi, string $status) use ($add, $from, $until) {
			if (!isset($start)) return;
			$s = Carbon::parse(max(substr((string)$start, 0, 10), $from));
			$e = Carbon::parse(min(substr((string)($end ?? $start), 0, 10), $until));
			for ($d = $s->copy(); $d->lte($e); $d->addDay()) $add($d->format('Y-m-d'), $type, $deskripsi, $status);
		};
		$basic = fn($t) => match (true) {
			isset($t->canceled_at) => "Canceled",
			isset($t->rejected_at) => "Rejected",
			isset($t->approved_at) => "Approved",
			default => "Pending",
		};
		$booking = fn($t) => match (true) {
			isset($t->canceled_at) => "Canceled",
			isset($t->issued_at) => "Issued",
			isset($t->confirmed_at) => "Confirmed",
			isset($t->rejected_at) => "Rejected",
			isset($t->booking_at) => "Booked",
			default => "Pending",
		};

		TrnCutiDetailModel::with('cuti')->whereBetween('date', [$from, $until])->whereHas('cuti', fn($q) => $q->where('nik', $nik))->get()
			->each(fn($d) => $add($d->date, "cuti", $d->cuti->reason, LeaveSaldoService::status($d->cuti)));

		TrnIzinDetailModel::with('izin')->whereBetween('date', [$from, $until])->whereHas('izin', fn($q) => $q->where('nik', $nik))->get()
			->each(fn($d) => $add($d->date, "izin", $d->izin->reason, $basic($d->izin)));

		TrnDinasModel::where('nik', $nik)->whereDate('start_date', '<=', $until)->whereDate('end_date', '>=', $from)->get()
			->each(fn($t) => $range($t->start_date, $t->end_date, "dinas", $t->tujuan_dinas, $basic($t)));

		// Trip alur baru milik karyawan ini (juga yang dibuat atasannya), sampai hari absen terakhirnya
		TrnDinasNewModel::where('nik', $nik)->whereDate('start_date', '<=', $until)->whereDate('end_date', '>=', $from)->get()
			->each(fn($t) => $range($t->start_date, $t->attendance_end ?? $t->end_date, "dinas_request", $t->purpose, $this->dinas_request_basic_status($t)));

		TrnMedicalModel::where('nik', $nik)->whereBetween(DB::raw('DATE(created_at)'), [$from, $until])->get()
			->each(fn($m) => $add($m->created_at, "medical", $m->diagnosa, match (true) {
				isset($m->canceled_at) => "Canceled",
				isset($m->rejected_hrd_at) => "Rejected by HR",
				isset($m->rejected_superior_at) => "Rejected",
				isset($m->approved_hrd_at) => "Approved by HR",
				isset($m->approved_superior_at) => "Approved",
				default => "Pending",
			}));

		TrnTransportModel::where('nik', $nik)->whereBetween(DB::raw('DATE(departure_date)'), [$from, $until])->get()
			->each(fn($t) => $add($t->departure_date, "transport", $t->deskripsi, $booking($t)));

		TrnAkomodasiModel::where('nik', $nik)->whereDate('start_date', '<=', $until)->whereDate('end_date', '>=', $from)->get()
			->each(fn($t) => $range($t->start_date, $t->end_date, "akomodasi", $t->deskripsi, $booking($t)));

		// Pengajuan koreksi absen (yang disetujui atasan juga mengubah baris kehadiran di daily_activity)
		TrnAttendanceModel::where('nik', $nik)->whereBetween('date', [$from, $until])->get()
			->each(fn($a) => $add($a->date, "attendance_correction", "Correction " . substr((string)$a->time_in, 0, 5) . " - " . substr((string)$a->time_out, 0, 5), match (true) {
				isset($a->canceled_at) => "Canceled",
				isset($a->rejected_hrd_at) => "Rejected by HR",
				isset($a->rejected_superior_at) => "Rejected",
				isset($a->approved_superior_at) => "Approved",
				default => "Pending",
			}));

		// PTK (permintaan tenaga kerja) yang dibuat karyawan ini, di tanggal submit
		TrnTalentRequestModel::with(['approvers', 'struktur_organisasi_detail.trn_posisi.posisi'])->where('created_by', $nik)
			->whereBetween(DB::raw('DATE(created_at)'), [$from, $until])->get()
			->each(function ($p) use ($add) {
				$posisi = $p->struktur_organisasi_detail?->trn_posisi?->posisi;
				$add($p->created_at, "ptk", trim($p->kode . " · " . ($posisi?->alias ?: $posisi?->nama ?: ''), " ·"), match ($p->state) {
					'canceled' => "Canceled",
					'closed' => "Closed",
					'approved' => "Approved",
					default => "Pending",
				});
			});

		return $items;
	}

	public function daily_activity(Request $request)
	{
		$nik = (string)$this->getNik($request->bearerToken());
		$date = $request->input('date');
		if (!is_string($date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
			$res["message"] = __('domain.date_must_be_y_m_d_14e18a');
			$this->jsonFalse($res);
		}

		$merge = array_map(fn($i) => ["type" => $i["type"], "deskripsi" => $i["deskripsi"], "status" => $i["status"]], $this->activity_items($nik, $date, $date));

		// Jam absen hari itu, supaya "Wrong time?" ada rujukannya: kehadiran tercatat, atau "No record" di hari kerja yang sudah lewat
		$trn_activity = TrnActivityModel::with('activity')->where('nik', $nik)->where('date', $date)->first();
		$day_shift = (new ShiftService())->day($nik, $date);
		$hm = fn($t) => isset($t) && $t !== '' ? substr($t, 0, 5) : '--:--';
		$shift = isset($day_shift->waktu_masuk, $day_shift->waktu_keluar) ? $hm($day_shift->waktu_masuk) . " - " . $hm($day_shift->waktu_keluar) : null;

		if (isset($trn_activity) && $trn_activity->activity?->kategori == "kehadiran") {
			$name = strtolower($trn_activity->activity->nama);

			// Terlambat / pulang cepat terhadap shift yang berlaku di tanggal itu
			$lateness = $name == "mangkir" ? ['late' => 0, 'early' => 0] : ShiftService::lateness($day_shift, $trn_activity->time_in, $trn_activity->time_out);
			$notes = array_filter([
				$lateness['late'] > 0 ? __('domain.attendance_late_minutes', ['min' => $lateness['late']]) : null,
				$lateness['early'] > 0 ? __('domain.attendance_left_early_minutes', ['min' => $lateness['early']]) : null,
			]);

			$merge[] = [
				"type" => "attendance",
				"deskripsi" => $name == "mangkir"
					? "--:-- (mangkir)"
					: $hm($trn_activity->time_in) . " - " . $hm($trn_activity->time_out) . " (" . $name . ")" . (count($notes) ? " · " . implode(", ", $notes) : ""),
				"status" => $name,
				"shift" => $shift,
				"late_minutes" => $lateness['late'],
				"early_minutes" => $lateness['early'],
			];
		} else if (!isset($trn_activity) && $date < Carbon::today()->format('Y-m-d') && isset($shift)
			&& !TrnHariLiburModel::whereDate('date', $date)->exists()
			&& !isset(app(MassLeaveService::class)->forNik($nik, $date, $date)[$date])) {
			$merge[] = [
				"type" => "attendance",
				"deskripsi" => "--:-- - --:-- · " . __('domain.attendance_no_clock_in'),
				"status" => __('domain.attendance_no_record'),
				"shift" => $shift,
				"late_minutes" => 0,
				"early_minutes" => 0,
			];
		}

		$res["data"] = $merge;
		$this->jsonTrue($res);
	}

	/**
	 * Tanda di kalender Activity: tanggal-tanggal di [month] (Y-m) yang punya kehadiran atau pengajuan apa pun statusnya, dengan
	 * jenisnya. Pengajuan dari activity_items yang sama dengan daily_activity, jadi setiap hari yang punya baris punya titik.
	 */
	public function monthly_activity(Request $request)
	{
		$nik = (string)$this->getNik($request->bearerToken());
		$month = $request->input('month');
		if (!is_string($month) || !preg_match('/^\d{4}-\d{2}$/', $month)) {
			$res["message"] = __('domain.month_must_be_y_m_32ddb0');
			$this->jsonFalse($res);
		}

		$first = Carbon::createFromFormat('!Y-m', $month)->startOfMonth();
		$from = $first->format('Y-m-d');
		$until = $first->copy()->endOfMonth()->format('Y-m-d');

		$days = [];
		foreach ($this->activity_items($nik, $from, $until) as $item) {
			$type = match ($item["type"]) {
				"dinas_request" => "dinas",
				"attendance_correction" => "attendance",
				default => $item["type"],
			};
			$days[$item["date"]][$type] = true;
		}

		TrnActivityModel::with('activity')->where('nik', $nik)->whereBetween('date', [$from, $until])->get()
			->each(function ($a) use (&$days) {
				$kategori = $a->activity?->kategori;
				$days[substr((string)$a->date, 0, 10)][$kategori == 'kehadiran' ? 'attendance' : ($kategori ?? 'attendance')] = true;
			});

		ksort($days);
		$res["data"] = collect($days)->map(fn($types, $date) => ["date" => $date, "types" => array_keys($types)])->values();
		$this->jsonTrue($res);
	}
}
