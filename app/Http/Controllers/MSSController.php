<?php

namespace App\Http\Controllers;

use App\Http\Requests\CreateTalentRequestRequest;
use App\Http\Requests\DashboardPersonalRequest;
use App\Http\Requests\GetEmployeeRequest;
use App\Http\Requests\ListTalentRequestRequest;
use App\Http\Requests\VacantPositionsRequest;
use App\Models\BiodataModel;
use App\Models\TipeKaryawanModel;
use App\Models\KpiResultAchievementModel;
use App\Models\KpiResultModel;
use App\Models\PerusahaanModel;
use App\Models\TalentRequestRuleModel;
use App\Models\TrnRiwayatTingkatJabatanModel;
use App\Models\TrnTalentRequestApproverModel;
use App\Models\TrnTalentRequestBahasaModel;
use App\Models\TrnTalentRequestModel;
use App\Services\TalentRequestApproverPicker;
use App\Services\TalentRequestNotificationService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class MSSController extends BaseController
{
	public function getEmployee(GetEmployeeRequest $request, string $nik)
	{
		// Self, a subordinate in the user's branch, or anyone for super admin (roles_00_employee)
		if (!$this->can_see_employee((string)$this->getNik($request->bearerToken()), $nik)) {
			$res["message"] = __('domain.employee_is_not_your_team_member_0c61c9');
			$this->jsonFalse($res, 403);
		}

		$biodata = BiodataModel::with([
			'riwayat_posisi.trn_posisi' => function ($query) {
				$query->with([
					'posisi',
					'trn_department' => fn($q) => $q->with(['department', 'lokasi.kota'])
				]);
			},
			'riwayat_detail_perusahaan.detail_perusahaan.lokasi',
			'riwayat_tingkat_jabatan',
			'riwayat_tipe_karyawan.tipe_karyawan',
		])->where('nik', $nik)->first();

		if (!isset($biodata)) {
			$res["message"] = __('domain.employee_not_found_70c437');
			$this->jsonFalse($res, 404);
		}

		// Return only the fields the app needs, never the raw model
		$res['message'] = __('domain.ok_565339');
		$res["data"] = [
			"nik" => $biodata->nik,
			"nama_lengkap" => $biodata->nama,
			"jabatan" => \App\Support\PositionName::forNiks([$biodata->nik])[(string)$biodata->nik] ?? $biodata->riwayat_posisi?->trn_posisi?->posisi?->nama,
			"nama_lokasi" => $biodata->riwayat_detail_perusahaan?->detail_perusahaan?->lokasi?->nama,
			"tgl_lahir" => $biodata->tanggal_lahir,
			"tgl_bergabung" => $biodata->riwayat_tingkat_jabatan?->tanggal_awal,
			"email_pribadi" => $biodata->email_pribadi ?? $biodata->email_kantor,
			"tipe_karyawan" => $biodata->riwayat_tipe_karyawan?->tipe_karyawan?->nama,
			"photo_url" => $this->file_exists_check($biodata->nik, 'employee_photo'),
		];
		$this->jsonTrue($res);
	}

	/**
	 * GET /dashboard_personal?nik=&tahun=&bulan= — KPI result of one person for one month (bsc.kpi_result).
	 * Without tahun/bulan, the latest month that has been rated. detail = one row per indicator (kpi_result_sub_group).
	 */
	public function dashboardPersonal(DashboardPersonalRequest $request)
	{
		$nik = (string)$request->input('nik');

		// Self, a subordinate in the user's branch, or anyone for super admin (roles_00_employee)
		if (!$this->can_see_employee((string)$this->getNik($request->bearerToken()), $nik)) {
			$res["message"] = __('domain.employee_is_not_your_team_member_0c61c9');
			$this->jsonFalse($res, 403);
		}

		$query = KpiResultModel::with('groups.sub_groups.achievement')->where('nik', $nik);
		if ($request->filled('tahun')) {
			$query->where('year', (int)$request->input('tahun'))->where('month', (int)$request->input('bulan'));
		} else {
			$query->orderByDesc('year')->orderByDesc('month');
		}
		$result = $query->first();

		if (!isset($result)) {
			$res["message"] = __('domain.kpi_result_not_found_e7ef8a');
			$this->jsonFalse($res, 404);
		}

		$previousMonth = Carbon::create($result->year, $result->month)->subMonth();
		$previous = KpiResultModel::where('nik', $nik)
			->where('year', $previousMonth->year)
			->where('month', $previousMonth->month)
			->first();

		// Ranked by point then achievement among people of the same level in the same month
		$peers = KpiResultModel::where('level', $result->level)->where('year', $result->year)->where('month', $result->month);
		$ranking = (clone $peers)->where(function ($q) use ($result) {
				$q->where('point', '>', $result->point)
					->orWhere(fn($q) => $q->where('point', $result->point)->where('achievement', '>', $result->achievement));
			})->count() + 1;

		$detail = $result->groups->flatMap(fn($group) => $group->sub_groups)->map(function ($item) use ($result) {
			$history = [];
			foreach (KpiResultAchievementModel::MONTHS as $month => $column) {
				if ($month > $result->month) break;
				$value = $item->achievement?->{$column};
				if ($value === null) continue;
				$history[] = [
					"periode" => sprintf('%04d-%02d', $result->year, $month),
					"achievement" => round($value, 1),
				];
			}

			return [
				"nama_kpi" => $item->nama_kpi,
				"uom" => $item->uom,
				"weight" => round($item->weight, 1),
				"point" => round($item->point, 1),
				"total_achievement" => round($item->total_achievement, 1),
				"total_target" => $this->formatKpiValue($item->total_target, $item->uom),
				"total_actual" => $this->formatKpiValue($item->total_actual, $item->uom),
				"history" => $history,
			];
		})->values();

		$res['message'] = __('domain.ok_565339');
		$res["data"] = [
			"nik" => $result->nik,
			"periode" => sprintf('%04d-%02d', $result->year, $result->month),
			"achievement" => round($result->achievement, 1),
			"previous_achievement" => $previous ? round($previous->achievement, 1) : null,
			"final_result" => $result->final_result,
			"ranking" => $ranking,
			"ranking_of" => $peers->count(),
			"point" => round($result->point, 1),
			"max_point" => round($result->weight * KpiResultModel::MAX_RATING, 1),
			"detail" => $detail,
		];
		$this->jsonTrue($res);
	}

	/** 103.1 -> "103,1%" for % indicators, "3.463,6" for the rest (uom is sent separately). */
	private function formatKpiValue($value, ?string $uom): ?string
	{
		if ($value === null) return null;

		$formatted = rtrim(rtrim(number_format((float)$value, 2, ',', '.'), '0'), ',');
		return str_starts_with((string)$uom, '%') ? $formatted . '%' : $formatted;
	}

	private const TALENT_REQUEST_RELATIONS = [
		'struktur_organisasi_detail.trn_posisi' => ['posisi', 'trn_department.department', 'trn_department.lokasi'],
		'approvers.biodata',
		'approvers.struktur_organisasi_detail.trn_posisi.posisi',
		'created_by_biodata.riwayat_posisi.trn_posisi.posisi',
		'canceled_by_biodata',
		'od_by_biodata',
		'bahasa',
		'tipe_karyawan',
		'digantikan_biodata',
	];

	/** Structure nodes [nik] holds today (trn_struktur_organisasi, started and not ended), with allow_request_ptk. */
	private function heldNodes(string $nik): array
	{
		$hr_mst = resolve('db_prefix') . resolve('db_hr_master');
		$hr_trn = resolve('db_prefix') . resolve('db_hr_transaksi');
		$today = Carbon::now(resolve('app_timezone'))->toDateString();

		return DB::select("SELECT n.id, n.allow_request_ptk
			FROM {$hr_trn}trn_struktur_organisasi m
			INNER JOIN {$hr_mst}mst_struktur_organisasi_detail n ON n.id = m.id_so_detail
			WHERE m.nik = ? AND m.start_date <= ? AND (m.end_date IS NULL OR m.end_date > ?)", [$nik, $today, $today]);
	}

	/**
	 * What the user may do with PTK:
	 * - can_request: holds a structure node with mst_struktur_organisasi_detail.allow_request_ptk = 1 (set per node in HRIS;
	 *   default 1 for kode_group_tingkat_jabatan E and up) AND the grade group is at least the company's min_grup_requester.
	 * - can_approve: grade group at least min_grup_requester + the company's min_level_atas (the lowest group that can ever
	 *   approve a PTK of the lowest requester), or listed as approver of a PTK (approvers are picked from the structure
	 *   when the PTK is created, and the approve endpoint only checks that list).
	 * The company is the user's own (TrnTalentRequestModel::companyOf); without a rule row the defaults apply.
	 * The grade group is mst_tingkat_jabatan.kode_grup_tingkat_jabatan, or the first letter of the grade code.
	 */
	private function talentRequestAccess(string $nik): array
	{
		$riwayat = TrnRiwayatTingkatJabatanModel::with('tingkat_jabatan')->where('nik', $nik)->latest('id')->first();
		$kode = $riwayat?->kode_tingkat_jabatan ?: null;
		$group = $kode ? strtoupper((string)($riwayat->tingkat_jabatan?->kode_grup_tingkat_jabatan ?: substr($kode, 0, 1))) : null;

		[, $levels_above, $min_request] = TalentRequestRuleModel::forCompany(TrnTalentRequestModel::companyOf($nik));
		$min_approve = TalentRequestApproverPicker::targetGroup($min_request, $levels_above);
		$is_approver = TrnTalentRequestModel::whereHas('approvers', fn($q) => $q->where('nik', $nik))->exists();
		return [
			'kode_tingkat_jabatan' => $kode,
			'kode_group_tingkat_jabatan' => $group,
			'can_request' => TalentRequestApproverPicker::groupAtLeast($group, $min_request)
				&& collect($this->heldNodes($nik))->contains(fn($n) => (int)$n->allow_request_ptk === 1),
			'can_approve' => TalentRequestApproverPicker::groupAtLeast($group, $min_approve) || $is_approver,
			'min_group_request' => $min_request,
			'min_group_approve' => $min_approve,
		];
	}

	/** GET /talent_request/access — whether the user may request / approve PTK, and how many PTKs wait for them. */
	public function talentRequestAccessInfo(Request $request)
	{
		$nik = (string)$this->getNik($request->bearerToken());
		$access = $this->talentRequestAccess($nik);

		$waiting_me = $access['can_approve']
			? $this->waitingForApprover(TrnTalentRequestModel::inState('pending'), $nik)->count()
			: 0;

		$res['message'] = __('domain.ok_565339');
		$res['data'] = ['nik' => $nik, ...$access, 'waiting_me' => $waiting_me];
		return $this->jsonTrue($res);
	}

	/** PTKs where [nik] is an approver and has not approved yet. */
	private function waitingForApprover($query, string $nik)
	{
		return $query->whereHas('approvers', fn($q) => $q->where('nik', $nik)->whereNull('approved_at'));
	}

	/**
	 * Vacant structure nodes below the nodes [nik] holds today that allow PTK requests (allow_request_ptk = 1; children,
	 * grandchildren, ...; the user's own nodes excluded),
	 * with their position, department and location, ordered by department then position name. [search] matches the
	 * position or department name, [id] limits it to one node (to check a node before a PTK is created).
	 */
	private function vacantNodes(string $nik, ?string $search = null, ?int $id = null): array
	{
		$hr_mst = resolve('db_prefix') . resolve('db_hr_master');
		$hr_trn = resolve('db_prefix') . resolve('db_hr_transaksi');
		$today = Carbon::now(resolve('app_timezone'))->toDateString();

		// Bindings follow the order of the placeholders in the SQL below
		$bindings = [$nik, $today, $today, $nik, $today, $today];
		$where = '';
		if ($search !== null && trim($search) !== '') {
			$like = '%' . addcslashes(mb_strtolower(trim($search)), '%_\\') . '%';
			$where .= ' AND (LOWER(p.nama) LIKE ? OR LOWER(n.alias) LIKE ? OR LOWER(d.nama) LIKE ?)';
			array_push($bindings, $like, $like, $like);
		}
		if ($id !== null) {
			$where .= ' AND n.id = ?';
			$bindings[] = $id;
		}

		$nodes = DB::select("WITH RECURSIVE below AS (
				SELECT c.id, 1 AS lvl
				FROM {$hr_mst}mst_struktur_organisasi_detail c
				WHERE c.id_so_detail IN (
					SELECT m.id_so_detail FROM {$hr_trn}trn_struktur_organisasi m
					INNER JOIN {$hr_mst}mst_struktur_organisasi_detail h ON h.id = m.id_so_detail AND h.allow_request_ptk = 1
					WHERE m.nik = ? AND m.start_date <= ? AND (m.end_date IS NULL OR m.end_date > ?)
				)
				UNION ALL
				SELECT c.id, b.lvl + 1
				FROM {$hr_mst}mst_struktur_organisasi_detail c
				INNER JOIN below b ON c.id_so_detail = b.id
				WHERE b.lvl < 50
			)
			SELECT n.id, n.id_so_detail AS parent_id, n.kode_group_tingkat_jabatan AS grup, n.budget, n.alias,
				p.kode AS posisi_kode, p.nama AS posisi_nama,
				d.kode AS department_kode, d.nama AS department_nama,
				l.kode AS lokasi_kode, l.nama AS lokasi_nama
			FROM (SELECT DISTINCT id FROM below) b
			INNER JOIN {$hr_mst}mst_struktur_organisasi_detail n ON n.id = b.id
			LEFT JOIN {$hr_trn}trn_posisi tp ON tp.id = n.id_trn_posisi
			LEFT JOIN {$hr_mst}mst_posisi p ON p.kode = tp.kode_posisi
			LEFT JOIN {$hr_trn}trn_department td ON td.id = tp.id_trn_department
			LEFT JOIN {$hr_mst}mst_department d ON d.kode = td.kode_department
			LEFT JOIN {$hr_mst}mst_lokasi l ON l.kode = td.kode_lokasi
			WHERE n.id NOT IN (
				SELECT o.id_so_detail FROM {$hr_trn}trn_struktur_organisasi o
				WHERE o.nik = ? AND o.start_date <= ? AND (o.end_date IS NULL OR o.end_date > ?)
			)
			$where
			ORDER BY d.nama, p.nama, n.id", $bindings);

		// Only nodes with at least one empty seat, each with its seats
		return array_values(array_filter($this->withSlots($nodes), fn($node) => count($node->slots) > 0));
	}

	/**
	 * Empty seats of each node, the same way HRIS draws VACANT boxes: budget minus current holders (trn_struktur_organisasi
	 * active today), plus current holders who are no longer active (resigned, or their latest position ended). Each seat:
	 * replacement (the person who sat there: the inactive holder, else the latest past holder not counted yet; null = new seat),
	 * vacant_since, and pending_talent_request (pending PTKs fill seats in order, by jumlah_kebutuhan).
	 */
	private function withSlots(array $nodes): array
	{
		if (!$nodes) return $nodes;
		$hr_mst = resolve('db_prefix') . resolve('db_hr_master');
		$hr_trn = resolve('db_prefix') . resolve('db_hr_transaksi');
		$today = Carbon::now(resolve('app_timezone'))->toDateString();
		$ids = array_map(fn($n) => (int)$n->id, $nodes);

		$trn = DB::table("{$hr_trn}trn_struktur_organisasi as t")
			->leftJoin("{$hr_mst}mst_biodata as b", 'b.nik', '=', 't.nik')
			->whereIn('t.id_so_detail', $ids)->where('t.start_date', '<=', $today)
			->orderByDesc('t.end_date')->orderByDesc('t.id')
			->get(['t.id_so_detail', 't.nik', 't.end_date', 'b.nama', 'b.tanggal_resign'])->groupBy('id_so_detail');
		$niks = $trn->flatten(1)->pluck('nik')->unique()->all();
		$position_end = DB::table("{$hr_trn}trn_riwayat_posisi")->whereIn('nik', $niks)->orderBy('id')->pluck('tanggal_akhir', 'nik');

		// Only PTKs of a kind of hire that takes a seat of the structure (mst_tipe_karyawan.check_so = 1) hold an empty seat
		// A PTK keeps its seat until it is closed or canceled: pending, approved, or approved and posted to the portal
		$pending = TrnTalentRequestModel::with('approvers')->whereNull('canceled_at')->whereNull('closed_at')
			->whereIn('kode_tipe_karyawan', TipeKaryawanModel::where('check_so', 1)->pluck('kode'))
			->whereIn('id_struktur_organisasi_detail', $ids)->orderBy('kode')
			->get(['kode', 'id_struktur_organisasi_detail', 'jumlah_kebutuhan', 'jumlah_approver', 'canceled_at', 'closed_at'])->groupBy('id_struktur_organisasi_detail');
		$posted = $pending->isEmpty() ? [] : DB::table(resolve('db_prefix') . resolve('db_talent_recruitment') . 'trn_job_vacancy')
			->whereIn('kode_talent_request', $pending->flatten(1)->pluck('kode')->all())->whereNotNull('posted_at')
			->pluck('kode_talent_request')->flip()->all();

		$companyNames = [];
		$company = function (string $nik, ?string $day) use (&$companyNames) {
			$kode = TrnTalentRequestModel::companyOf($nik, $day);
			if (!$kode) return null;
			$companyNames[$kode] ??= PerusahaanModel::where('kode', $kode)->value('nama');

			return ['kode' => $kode, 'nama' => $companyNames[$kode]];
		};
		/** @var array<string, string> $status PTK kode => pending, approved or posted */
		$status = [];
		$ended = fn($date) => $date !== null && $date !== '' && !str_starts_with((string)$date, '0000') && substr((string)$date, 0, 10) < $today;
		foreach ($nodes as $node) {
			$rows = $trn->get($node->id, collect());
			$current = $rows->filter(fn($r) => $r->end_date === null || substr((string)$r->end_date, 0, 10) > $today);
			$inactive = $current->filter(fn($r) => ($r->tanggal_resign !== null && !str_starts_with((string)$r->tanggal_resign, '0000') && substr((string)$r->tanggal_resign, 0, 10) <= $today)
				|| $ended($position_end[$r->nik] ?? null));
			$past = $rows->filter(fn($r) => $r->end_date !== null && substr((string)$r->end_date, 0, 10) <= $today)
				->reject(fn($r) => $current->contains('nik', $r->nik))->unique('nik')->values();

			$seats = [];
			foreach ($inactive as $r) {
				$last_day = $r->tanggal_resign ?? $position_end[$r->nik] ?? null;
				$seats[] = ['replacement' => $r, 'since' => $last_day, 'last_day' => $last_day];
			}
			for ($i = 0; $i < max(0, (int)$node->budget - $current->count()); $i++) {
				$r = $past[$i] ?? null;
				$seats[] = ['replacement' => $r, 'since' => $r ? Carbon::parse($r->end_date)->addDay()->toDateString() : null, 'last_day' => $r?->end_date];
			}

			// Pending PTKs take seats in order (a PTK can ask for more than one person)
			$queue = [];
			foreach ($pending->get($node->id, collect()) as $ptk) {
				$status[$ptk->kode] = isset($posted[$ptk->kode]) ? 'posted' : $ptk->state;
				for ($k = 0; $k < max(1, (int)$ptk->jumlah_kebutuhan); $k++) $queue[] = $ptk->kode;
			}
			$node->slots = array_map(fn($seat, $i) => [
				'replacement' => $seat['replacement'] ? [
					'nik' => (string)$seat['replacement']->nik,
					'nama' => $seat['replacement']->nama,
					// the company a replacement PTK of this seat keeps (the person's company on their last day)
					'perusahaan' => $company((string)$seat['replacement']->nik, $seat['last_day'] ? substr((string)$seat['last_day'], 0, 10) : null),
					// Last working day of the person replaced (pre-fills tanggal_terakhir_bekerja)
					'tanggal_terakhir_bekerja' => $seat['last_day'] ? substr((string)$seat['last_day'], 0, 10) : null,
				] : null,
				'vacant_since' => $seat['since'] ? substr((string)$seat['since'], 0, 10) : null,
				// the PTK holding this seat (any state that is not closed or canceled) and its status: pending, approved or posted
				'pending_talent_request' => $queue[$i] ?? null,
				'request_status' => isset($queue[$i]) ? $status[$queue[$i]] : null,
			], $seats, array_keys($seats));
		}
		return $nodes;
	}

	/** Position (alias, else the position name) and today's holders of structure nodes [ids]: [id => {posisi, orang: [{nik, nama}]}]. */
	private function nodeHolders(array $ids): array
	{
		$ids = array_values(array_unique($ids));
		if (!$ids) return [];
		$hr_mst = resolve('db_prefix') . resolve('db_hr_master');
		$hr_trn = resolve('db_prefix') . resolve('db_hr_transaksi');
		$today = Carbon::now(resolve('app_timezone'))->toDateString();

		$nodes = DB::table("{$hr_mst}mst_struktur_organisasi_detail as n")
			->leftJoin("{$hr_trn}trn_posisi as tp", 'tp.id', '=', 'n.id_trn_posisi')
			->leftJoin("{$hr_mst}mst_posisi as p", 'p.kode', '=', 'tp.kode_posisi')
			->whereIn('n.id', $ids)->get(['n.id', 'n.alias', 'p.nama'])->keyBy('id');
		$people = DB::table("{$hr_trn}trn_struktur_organisasi as t")
			->join("{$hr_mst}mst_biodata as b", 'b.nik', '=', 't.nik')
			->whereIn('t.id_so_detail', $ids)->where('t.start_date', '<=', $today)
			->where(fn($q) => $q->whereNull('t.end_date')->orWhere('t.end_date', '>', $today))
			->orderBy('b.nama')->get(['t.id_so_detail', 't.nik', 'b.nama'])->groupBy('id_so_detail');

		$out = [];
		foreach ($nodes as $id => $node) {
			$out[(int)$id] = [
				"id_struktur_organisasi_detail" => (int)$id,
				"posisi" => $node->alias ?: $node->nama,
				"orang" => ($people[$id] ?? collect())->map(fn($p) => ["nik" => (string)$p->nik, "nama" => $p->nama])->values()->all(),
			];
		}
		return $out;
	}

	/**
	 * GET /talent_request/form_options — the choices of the PTK form (same values as api-portal-recruitment). Kinds of hire are
	 * the active rows of hr_master.mst_tipe_karyawan marked is_ptk = 1 in HRIS, with bulan (pre-fills durasi_bulan; 0 = no end) and
	 * check_so (1 = takes an empty seat of the structure, 0 = outside the structure budget, placed on a position below the requester).
	 */
	public function talentRequestFormOptions(Request $request)
	{
		$labels = fn(array $values, array $names) => array_map(fn($v) => ["kode" => $v, "nama" => $names[$v] ?? $v], $values);
		$types = TipeKaryawanModel::where('is_ptk', 1)->where('aktif', 1)->orderBy('nama')->get(['kode', 'nama', 'bulan', 'check_so'])
			->map(fn($t) => ["kode" => $t->kode, "nama" => ucwords(strtolower($t->nama)), "bulan" => (int)$t->bulan, "check_so" => (bool)$t->check_so])->values();

		$res['message'] = __('domain.ok_565339');
		$res['data'] = [
			// Kinds of hire a PTK may use (HRIS: is_ptk = 1); check_so decides whether it takes a seat of the structure
			"tipe_karyawan" => $types,
			"alasan_kebutuhan" => $labels(TrnTalentRequestModel::NEED_REASONS, ['penggantian' => 'Replacement', 'posisi_baru' => 'New position']),
			"keterangan_penggantian" => $labels(TrnTalentRequestModel::REPLACEMENT_REASONS, ['resign' => 'Resign', 'promosi' => 'Promotion', 'mutasi' => 'Transfer', 'terminasi' => 'Termination', 'pensiun' => 'Retirement']),
			"pendidikan_minimum" => $labels(TrnTalentRequestModel::EDUCATION_LEVELS, ['SMA/SMK' => 'SMA/SMK', 'D1/D2/D3' => 'Diploma 1/2/3', 'D4/S1' => 'D4/S1', 'S2/S3' => 'S2/S3']),
			"status_pernikahan" => $labels(TrnTalentRequestModel::MARITAL_STATUSES, ['menikah' => 'Married', 'lajang' => 'Single', 'tidak_ditentukan' => 'Not specified']),
			"bahasa" => $labels(TrnTalentRequestModel::LANGUAGES, ['English' => 'English', 'Mandarin' => 'Mandarin', 'Indonesia' => 'Indonesian']),
			"level_bahasa" => $labels(TrnTalentRequestModel::LANGUAGE_LEVELS, ['tidak_perlu' => 'Not needed', 'dasar' => 'Basic', 'menengah' => 'Intermediate', 'mahir' => 'Fluent']),
		];
		return $this->jsonTrue($res);
	}

	/**
	 * GET /talent_request/prefill?id_struktur_organisasi_detail= — the starting text of the PTK form for the position of a
	 * structure node, from the master hr_master.mst_posisi_detail, to be edited by the requester (the master is never changed).
	 * Same text as api-portal-recruitment TalentRequest::prefill():
	 * - deskripsi_pekerjaan: per master row in id order, main_desc then job_desc (new line), rows apart by a blank line
	 * - kompetensi_wajib: blocks "General:", "Core:", "Managerial:", "Teknikal:" (job_req_general|core|managerial|teknikal)
	 * - kompetensi_tambahan: block "Sertifikasi:" (job_req_sertifikasi)
	 * A text is null when the master has none; uraian_pekerjaan = the raw master rows.
	 */
	public function talentRequestPrefill(Request $request)
	{
		$id = (int)$request->query('id_struktur_organisasi_detail');
		if ($id <= 0) return $this->jsonFalse(__('domain.id_struktur_organisasi_detail_is_required_c525b6'), 400);

		$hr_mst = resolve('db_prefix') . resolve('db_hr_master');
		$hr_trn = resolve('db_prefix') . resolve('db_hr_transaksi');
		$node = DB::table("{$hr_mst}mst_struktur_organisasi_detail as n")
			->leftJoin("{$hr_trn}trn_posisi as tp", 'tp.id', '=', 'n.id_trn_posisi')
			->where('n.id', $id)->first(['n.id', 'tp.kode_posisi']);
		if (!$node) return $this->jsonFalse(__('domain.structure_position_value_not_found_b1fac3', ['arg1' => ($id)]), 404);

		$rows = $node->kode_posisi ? DB::table("{$hr_mst}mst_posisi_detail")->where('kode_posisi', $node->kode_posisi)->orderBy('id')
			->get(['id', 'main_desc', 'job_desc', 'job_req_general', 'job_req_core', 'job_req_managerial', 'job_req_teknikal', 'job_req_sertifikasi'])
			->map(fn($row) => (array)$row)->all() : [];

		$desc = [];
		foreach ($rows as $row) {
			$parts = array_filter([trim((string)$row['main_desc']), trim((string)$row['job_desc'])], fn($part) => $part !== '');
			if ($parts) $desc[] = implode("\n", $parts);
		}
		$block = function (array $columns) use ($rows): ?string {
			$blocks = [];
			foreach ($columns as $column => $label) {
				$lines = array_filter(array_map(fn($row) => trim((string)$row[$column]), $rows), fn($text) => $text !== '');
				if ($lines) $blocks[] = $label . ":\n" . implode("\n", $lines);
			}
			return $blocks ? implode("\n\n", $blocks) : null;
		};

		$res['message'] = __('domain.ok_565339');
		$res['data'] = [
			"id_struktur_organisasi_detail" => (int)$node->id,
			"posisi_kode" => $node->kode_posisi,
			"deskripsi_pekerjaan" => $desc ? implode("\n\n", $desc) : null,
			"kompetensi_wajib" => $block(['job_req_general' => 'General', 'job_req_core' => 'Core', 'job_req_managerial' => 'Managerial', 'job_req_teknikal' => 'Teknikal']),
			"kompetensi_tambahan" => $block(['job_req_sertifikasi' => 'Sertifikasi']),
			"uraian_pekerjaan" => $rows,
		];
		return $this->jsonTrue($res);
	}

	/**
	 * GET /talent_request/intern_units — where an intern (magang) can be placed: the structure nodes the user holds today with
	 * allow_request_ptk = 1, with their position, department and location (auto fields of the intern PTK form; the intern
	 * reports to the requester). Usually one.
	 */
	public function talentRequestInternUnits(Request $request)
	{
		$nik = (string)$this->getNik($request->bearerToken());
		if (!$this->talentRequestAccess($nik)['can_request']) return $this->jsonFalse(__('domain.you_are_not_allowed_to_request_ptk_b0f050'), 403);

		$ids = collect($this->heldNodes($nik))->filter(fn($n) => (int)$n->allow_request_ptk === 1)->pluck('id')->map(fn($id) => (int)$id)->all();
		$hr_mst = resolve('db_prefix') . resolve('db_hr_master');
		$hr_trn = resolve('db_prefix') . resolve('db_hr_transaksi');
		$pick = fn($kode, $nama) => $kode === null ? null : ["kode" => $kode, "nama" => $nama];
		$me = BiodataModel::where('nik', $nik)->value('nama');

		$rows = $ids ? DB::table("{$hr_mst}mst_struktur_organisasi_detail as n")
			->leftJoin("{$hr_trn}trn_posisi as tp", 'tp.id', '=', 'n.id_trn_posisi')
			->leftJoin("{$hr_mst}mst_posisi as p", 'p.kode', '=', 'tp.kode_posisi')
			->leftJoin("{$hr_trn}trn_department as td", 'td.id', '=', 'tp.id_trn_department')
			->leftJoin("{$hr_mst}mst_department as d", 'd.kode', '=', 'td.kode_department')
			->leftJoin("{$hr_mst}mst_lokasi as l", 'l.kode', '=', 'td.kode_lokasi')
			->whereIn('n.id', $ids)->orderBy('n.id')
			->get(['n.id', 'n.alias', 'p.kode as posisi_kode', 'p.nama as posisi_nama', 'd.kode as department_kode', 'd.nama as department_nama', 'l.kode as lokasi_kode', 'l.nama as lokasi_nama'])
			: collect();

		$res['message'] = __('domain.ok_565339');
		$res['data'] = $rows->map(fn($r) => [
			"id_struktur_organisasi_detail" => (int)$r->id,
			"posisi" => $pick($r->posisi_kode, $r->alias ?: $r->posisi_nama),
			"department" => $pick($r->department_kode, $r->department_nama),
			"lokasi" => $pick($r->lokasi_kode, $r->lokasi_nama),
			// The intern reports to the requester
			"atasan" => ["id_struktur_organisasi_detail" => (int)$r->id, "posisi" => $r->alias ?: $r->posisi_nama, "orang" => [["nik" => $nik, "nama" => $me]]],
		])->values();
		return $this->jsonTrue($res);
	}

	/**
	 * GET /talent_request/intern_positions?id_struktur_organisasi_detail= — the positions an intern can take: every active node
	 * below the requester's unit in the structure (children, their children, ...), with position, department and location.
	 * The unit is one of the requester's intern units (intern_units), may be left out when they have one. An intern is not a
	 * seat: these nodes need no vacancy.
	 */
	public function talentRequestInternPositions(Request $request)
	{
		$nik = (string)$this->getNik($request->bearerToken());
		if (!$this->talentRequestAccess($nik)['can_request']) return $this->jsonFalse(__('domain.you_are_not_allowed_to_request_ptk_b0f050'), 403);

		$unit = $this->internUnitFor($nik, (int)$request->input('id_struktur_organisasi_detail'));
		if (!$unit) return $this->jsonFalse(__('domain.pick_one_of_your_units_intern_units_48f3f9'), 422);

		$res['message'] = __('domain.ok_565339');
		$res['data'] = $this->internPositions($unit);
		return $this->jsonTrue($res);
	}

	/** The requester's intern unit: [unit] when it is one of their nodes with allow_request_ptk = 1, else their only one, else 0. */
	private function internUnitFor(string $nik, int $unit): int
	{
		$units = collect($this->heldNodes($nik))->filter(fn($n) => (int)$n->allow_request_ptk === 1)->pluck('id')->map(fn($id) => (int)$id);
		if ($unit) return $units->contains($unit) ? $unit : 0;
		return $units->count() === 1 ? $units->first() : 0;
	}

	/** Active nodes below [unit] (all levels, nearest first) as [{id_struktur_organisasi_detail, level, posisi, department, lokasi}]. */
	private function internPositions(int $unit): array
	{
		$hr_mst = resolve('db_prefix') . resolve('db_hr_master');
		$hr_trn = resolve('db_prefix') . resolve('db_hr_transaksi');
		$today = Carbon::today(resolve('app_timezone'))->format('Y-m-d');
		$pick = fn($kode, $nama) => $kode === null ? null : ["kode" => $kode, "nama" => $nama];

		$rows = [];
		$level = [$unit];
		$seen = [$unit => true];
		for ($depth = 1; $level && $depth <= 10; $depth++) {
			$children = DB::table("{$hr_mst}mst_struktur_organisasi_detail as n")
				->leftJoin("{$hr_trn}trn_posisi as tp", 'tp.id', '=', 'n.id_trn_posisi')
				->leftJoin("{$hr_mst}mst_posisi as p", 'p.kode', '=', 'tp.kode_posisi')
				->leftJoin("{$hr_trn}trn_department as td", 'td.id', '=', 'tp.id_trn_department')
				->leftJoin("{$hr_mst}mst_department as d", 'd.kode', '=', 'td.kode_department')
				->leftJoin("{$hr_mst}mst_lokasi as l", 'l.kode', '=', 'td.kode_lokasi')
				->whereIn('n.id_so_detail', $level)
				->where(fn($q) => $q->whereNull('n.end_date')->orWhere('n.end_date', '>=', $today))
				->orderBy('n.id')
				->get(['n.id', 'n.alias', 'p.kode as posisi_kode', 'p.nama as posisi_nama', 'd.kode as department_kode', 'd.nama as department_nama', 'l.kode as lokasi_kode', 'l.nama as lokasi_nama']);

			$level = [];
			foreach ($children as $c) {
				if (isset($seen[(int)$c->id])) continue;
				$seen[(int)$c->id] = true;
				$level[] = (int)$c->id;
				$rows[] = [
					"id_struktur_organisasi_detail" => (int)$c->id,
					"level" => $depth,
					"posisi" => $pick($c->posisi_kode, $c->alias ?: $c->posisi_nama),
					"department" => $pick($c->department_kode, $c->department_nama),
					"lokasi" => $pick($c->lokasi_kode, $c->lokasi_nama),
				];
			}
		}
		return $rows;
	}

	/** GET /talent_request/vacant_positions?search=&page=&limit= — step 1 of a new PTK. */
	public function vacantPositions(VacantPositionsRequest $request)
	{
		$nik = (string)$this->getNik($request->bearerToken());
		if (!$this->talentRequestAccess($nik)['can_request']) return $this->jsonFalse(__('domain.you_are_not_allowed_to_request_ptk_b0f050'), 403);

		// One row per empty seat (a node with budget 2 and nobody in it gives two rows, like HRIS)
		$pick = fn($kode, $nama) => $kode === null ? null : ["kode" => $kode, "nama" => $nama];
		$nodes = $this->vacantNodes($nik, $request->input('search'));
		$superiors = $this->nodeHolders(array_filter(array_map(fn($n) => $n->parent_id ? (int)$n->parent_id : null, $nodes)));
		$rows = [];
		foreach ($nodes as $node) {
			foreach ($node->slots as $i => $slot) {
				$rows[] = [
					"id_struktur_organisasi_detail" => (int)$node->id,
					"slot" => $i + 1,
					"total_slot" => count($node->slots),
					"posisi" => $pick($node->posisi_kode, $node->alias ?: $node->posisi_nama),
					"department" => $pick($node->department_kode, $node->department_nama),
					"lokasi" => $pick($node->lokasi_kode, $node->lokasi_nama),
					"kode_group_tingkat_jabatan" => $node->grup,
					// Reports to (Form PTK no. 6): the node above and who holds it today
					"atasan" => $node->parent_id ? ($superiors[(int)$node->parent_id] ?? null) : null,
					// Someone sat here before: Replacement (penggantian); otherwise a new seat: Additional (penambahan)
					"replacement" => $slot['replacement'],
					"kategori_kebutuhan" => $slot['replacement'] ? 'penggantian' : 'penambahan',
					"vacant_since" => $slot['vacant_since'],
					"last_holder" => $slot['replacement'],
					"pending_talent_request" => $slot['pending_talent_request'],
					// pending / approved / posted while a PTK holds the seat (the app disables it), null when free
					"request_status" => $slot['request_status'],
					"request_status_label" => $slot['request_status'] ? __('domain.ptk_seat_status_' . $slot['request_status']) : null,
				];
			}
		}

		$page = max(1, (int)$request->query('page', 1));
		$limit = min(100, max(1, (int)$request->query('limit', 20)));
		$paginate = new LengthAwarePaginator(array_slice($rows, ($page - 1) * $limit, $limit), count($rows), $limit, $page, [
			'path' => $request->url(),
			'query' => $request->query(),
		]);
		$data = array_values($paginate->items());

		return $this->jsonTrue([
			"data" => $data,
			"next_page_url" => $paginate->nextPageUrl(),
			"total_data" => $paginate->total(),
			"message" => __('domain.get_vacant_positions_successfully_ce6260'),
		]);
	}

	/**
	 * POST /talent_request — the Form PTK (see CreateTalentRequestRequest). Creates a PTK (trn_talent_request, talent_recruitment)
	 * for one empty seat of a vacant node below the user, its languages (trn_talent_request_bahasa), and snapshots who may approve
	 * it into trn_talent_request_approver. kode is generated (PTKYYYYMM0001).
	 * Filled from the structure / master when not sent: tanggal_terakhir_bekerja (the replaced person's last day on that seat),
	 * durasi_bulan (mst_tipe_karyawan.bulan, empty when 0). jumlah_kebutuhan is always 1 (one PTK per seat).
	 */
	public function createTalentRequest(CreateTalentRequestRequest $request)
	{
		$nik = (string)$this->getNik($request->bearerToken());
		if ($nik === '') return $this->jsonFalse(__('domain.user_is_not_valid_3eb4c2'), 403);
		if (!$this->talentRequestAccess($nik)['can_request']) return $this->jsonFalse(__('domain.you_are_not_allowed_to_request_ptk_b0f050'), 403);

		// Kind of hire: only the ones HRIS allows for a PTK (mst_tipe_karyawan.is_ptk = 1). check_so = 1 takes an empty seat of the
		// structure (none vacant = no PTK of this kind); check_so = 0 is outside the structure budget, placed below the requester
		$tipe = TipeKaryawanModel::where('kode', $request->input('kode_tipe_karyawan'))->where('is_ptk', 1)->where('aktif', 1)->first();
		if (!$tipe) return $this->jsonFalse(__('domain.this_kind_of_hire_cannot_be_requested_in_a_ptk_a8965a'), 422);
		if (!$tipe->check_so) return $this->createOutsideStructureRequest($request, $nik);

		$id_so_detail = (int)$request->input('id_struktur_organisasi_detail');
		$node = $id_so_detail ? ($this->vacantNodes($nik, null, $id_so_detail)[0] ?? null) : null;
		if (!$node) {
			return $this->jsonFalse(__('domain.this_position_is_not_vacant_or_not_in_your_structure_6b9ac7'), 422);
		}
		// Each empty seat can have one pending PTK
		$free = array_values(array_filter($node->slots, fn($s) => $s['pending_talent_request'] === null));
		if (!$free) {
			$waiting = collect($node->slots)->pluck('pending_talent_request')->filter()->unique()->implode(', ');
			return $this->jsonFalse(__('domain.ptk_already_holds_every_empty_seat_of_this_position', ['arg1' => ($waiting)]), 409);
		}

		// Replacement: the person replaced must be the one who sat on a free seat of this position
		$seat = null;
		if ($request->input('alasan_kebutuhan') === 'penggantian') {
			$seat = collect($free)->first(fn($s) => ($s['replacement']['nik'] ?? null) === (string)$request->input('nik_digantikan'));
			if (!$seat) return $this->jsonFalse(__('domain.the_person_replaced_did_not_hold_an_empty_seat_of_this_position_cec13c'), 422);
		}

		$fields = collect($request->validated())->except(['bahasa', 'posisi_magang', 'id_posisi_magang'])->all();
		$fields['jumlah_kebutuhan'] = TrnTalentRequestModel::HEADCOUNT;
		// The seat is an empty seat of the structure budget (budget minus holders), so a PTK from it is always budgeted
		$fields['is_dianggarkan'] = true;
		if ($request->input('alasan_kebutuhan') !== 'penggantian') {
			$fields = [...$fields, 'nik_digantikan' => null, 'keterangan_penggantian' => null, 'tanggal_terakhir_bekerja' => null];
		} elseif (empty($fields['tanggal_terakhir_bekerja'])) {
			$fields['tanggal_terakhir_bekerja'] = $seat['replacement']['tanggal_terakhir_bekerja'] ?? null;
		}
		// a replacement joins the company of the person replaced; a new seat is left empty (chosen at the offering)
		$fields['kode_perusahaan'] = $fields['nik_digantikan']
			? TrnTalentRequestModel::companyOf($fields['nik_digantikan'], $fields['tanggal_terakhir_bekerja'] ?? null)
			: null;
		if (!array_key_exists('durasi_bulan', $fields) || $fields['durasi_bulan'] === null) {
			$bulan = (int)TipeKaryawanModel::where('kode', $fields['kode_tipe_karyawan'])->value('bulan');
			$fields['durasi_bulan'] = $bulan > 0 ? $bulan : null;
		}

		$requester_node = $this->requesterNodeFor($nik, $id_so_detail);
		if ($requester_node === null) return $this->jsonFalse(__('domain.this_position_is_not_in_your_structure_96a4a0'), 422);

		return $this->saveTalentRequest($request, $fields, $nik, $requester_node);
	}

	/**
	 * POST /talent_request with a kind of hire whose check_so = 0 (e.g. an intern): outside the structure budget, so there is no
	 * vacant seat. The requester picks their unit (one of their nodes with allow_request_ptk = 1) and the position, one of the
	 * nodes below that unit (id_posisi_magang, see intern_positions). The PTK is kept on that position node (posisi_magang = its
	 * name) and the approvers are the leaders above the requester's unit, as for any PTK. One PTK = one person. Not budgeted,
	 * no replacement.
	 */
	private function createOutsideStructureRequest(CreateTalentRequestRequest $request, string $nik)
	{
		$unit = $this->internUnitFor($nik, (int)$request->input('id_struktur_organisasi_detail'));
		if (!$unit) {
			return $this->jsonFalse(__('domain.pick_the_unit_the_intern_joins_one_of_your_positions_3d8906'), 422);
		}

		// the intern position is one of the positions below the unit, never typed or taken from the requester
		$posisi = collect($this->internPositions($unit))->firstWhere('id_struktur_organisasi_detail', (int)$request->input('id_posisi_magang'));
		if (!$posisi) {
			return $this->jsonFalse(__('domain.pick_the_intern_position_from_the_positions_below_you_in_the_structure_inter_c3e23c'), 422);
		}

		$fields = collect($request->validated())->except(['bahasa', 'id_posisi_magang'])->all();
		$fields = [
			...$fields,
			// the PTK sits on the picked position node; the approvers still come from the requester's unit
			'id_struktur_organisasi_detail' => $posisi['id_struktur_organisasi_detail'],
			'posisi_magang' => $posisi['posisi']['nama'] ?? null,
			'jumlah_kebutuhan' => TrnTalentRequestModel::HEADCOUNT,
			// An intern is a new place outside the structure budget
			'alasan_kebutuhan' => 'posisi_baru',
			'kategori_kebutuhan' => 'penambahan',
			'is_dianggarkan' => false,
			// a new place: the company is chosen at the offering
			'kode_perusahaan' => null,
			'nik_digantikan' => null,
			'keterangan_penggantian' => null,
			'tanggal_terakhir_bekerja' => null,
		];
		if (!array_key_exists('durasi_bulan', $fields) || $fields['durasi_bulan'] === null) {
			$bulan = (int)TipeKaryawanModel::where('kode', $fields['kode_tipe_karyawan'])->value('bulan');
			$fields['durasi_bulan'] = $bulan > 0 ? $bulan : null;
		}

		return $this->saveTalentRequest($request, $fields, $nik, $unit);
	}

	/**
	 * Snapshot the approvers (the requester's company rule: how many people, how many grade-group letters above the requester;
	 * see talentRequestApprovers), save the PTK with its languages, notify, and answer with the PTK row. Nobody eligible above the
	 * requester: the PTK is refused (422), nothing is saved.
	 */
	private function saveTalentRequest(CreateTalentRequestRequest $request, array $fields, string $nik, int $requester_node)
	{
		// the rule is the requester's company's (the PTK's own kode_perusahaan is empty for a new seat)
		[$count, $levels_above] = TalentRequestRuleModel::forCompany(TrnTalentRequestModel::companyOf($nik));
		$approvers = $this->talentRequestApprovers($requester_node, $nik, $count, $levels_above);
		if (!$approvers) return $this->jsonFalse(__('domain.ptk_no_eligible_approver_6ce3d1'), 422);
		// the number of approvals this PTK needs is kept with it, so a later change of the rule does not touch it
		$fields['jumlah_approver'] = count($approvers);

		$ptk = DB::transaction(function () use ($request, $fields, $nik, $approvers) {
			$ptk = TrnTalentRequestModel::createWithKode([
				...$fields,
				'created_by' => $nik,
				'updated_by' => $nik,
			]);
			foreach ($request->input('bahasa', []) as $bahasa) {
				TrnTalentRequestBahasaModel::create([
					'kode_talent_request' => $ptk->kode,
					'bahasa' => $bahasa['bahasa'],
					'level_tertulis' => $bahasa['level_tertulis'],
					'level_lisan' => $bahasa['level_lisan'],
					'created_by' => $nik,
					'updated_by' => $nik,
				]);
			}
			foreach ($approvers as $approver) {
				TrnTalentRequestApproverModel::create([
					'kode_talent_request' => $ptk->kode,
					'nik' => $approver['nik'],
					'id_struktur_organisasi_detail' => $approver['id_so_detail'],
					'created_by' => $nik,
					'updated_by' => $nik,
				]);
			}
			return $ptk;
		});

		$ptk = $this->loadTalentRequest($ptk->kode);
		$notify = app(TalentRequestNotificationService::class);
		$notify->created($ptk, $nik);

		$res['message'] = __('domain.ptk_created_successfully_f18e36');
		$res['data'] = $this->talentRequestRow($ptk, $nik);
		return $this->jsonTrue($res);
	}

	/**
	 * GET /talent_request?scope=&state=&waiting_me=&aktif=&page=&limit= — scope mine (default): PTKs I created;
	 * approver: PTKs I am an approver of (empty unless I may approve). Newest first.
	 * waiting_me=1 with scope=approver: only pending ones I have not approved yet (state is then pending).
	 */
	public function listTalentRequest(ListTalentRequestRequest $request)
	{
		$nik = (string)$this->getNik($request->bearerToken());
		$state = $request->input('state');

		$query = TrnTalentRequestModel::with(self::TALENT_REQUEST_RELATIONS)->orderByDesc('kode');
		if ($request->input('scope', 'mine') === 'approver') {
			if (!$this->talentRequestAccess($nik)['can_approve']) {
				$query->whereRaw('1 = 0');
			} elseif ($request->boolean('waiting_me')) {
				$state = 'pending';
				$this->waitingForApprover($query, $nik);
			} else {
				$query->whereHas('approvers', fn($q) => $q->where('nik', $nik));
			}
		} else {
			$query->where('created_by', $nik);
		}
		if ($request->filled('aktif')) $query->where('aktif', $request->boolean('aktif'));
		$query->inState($state);

		$page = max(1, (int)$request->query('page', 1));
		$limit = min(100, max(1, (int)$request->query('limit', 10)));
		$paginate = $query->paginate($limit, ['*'], 'page', $page)->withQueryString();

		return $this->jsonTrue([
			"data" => $paginate->getCollection()->map(fn($ptk) => $this->talentRequestRow($ptk, $nik))->values()->toArray(),
			"next_page_url" => $paginate->nextPageUrl(),
			"total_data" => $paginate->total(),
			"message" => __('domain.get_talent_request_successfully_fb5924'),
		]);
	}

	/** GET /talent_request/{kode} — one PTK, only for its requester and approvers. 404 when the kode does not exist. */
	public function showTalentRequest(Request $request, string $kode)
	{
		$nik = (string)$this->getNik($request->bearerToken());
		$ptk = TrnTalentRequestModel::with(self::TALENT_REQUEST_RELATIONS)->find($kode);
		if (!$ptk) return $this->jsonFalse(__('domain.ptk_value_not_found_cb4902', ['arg1' => ($kode)]), 404);
		if ($ptk->created_by !== $nik && !$ptk->approvers->contains('nik', $nik)) return $this->jsonFalse(__('domain.you_can_t_view_this_ptk_f19493'), 403);

		$res['message'] = __('domain.ok_565339');
		$res['data'] = [...$this->talentRequestRow($ptk, $nik), ...$this->talentRequestRecruitment($ptk->kode)];
		return $this->jsonTrue($res);
	}

	/** PUT /talent_request/{kode}/approve — one of the PTK's approvers, once, while the PTK is pending. */
	public function approveTalentRequest(Request $request, string $kode)
	{
		return $this->decideTalentRequest($kode, (string)$this->getNik($request->bearerToken()), 'approved');
	}

	/** PUT /talent_request/{kode}/cancel — any one of the PTK's approvers, while the PTK is pending. */
	public function cancelTalentRequest(Request $request, string $kode)
	{
		return $this->decideTalentRequest($kode, (string)$this->getNik($request->bearerToken()), 'canceled');
	}

	/** Every structure node: [id => {parent, grup}] (small table, read once per request). */
	private function structureNodes(): array
	{
		$hr_mst = resolve('db_prefix') . resolve('db_hr_master');
		return DB::table("{$hr_mst}mst_struktur_organisasi_detail")->get(['id', 'id_so_detail', 'kode_group_tingkat_jabatan'])
			->mapWithKeys(fn($n) => [(int)$n->id => ['parent' => $n->id_so_detail ? (int)$n->id_so_detail : null, 'grup' => strtoupper((string)$n->kode_group_tingkat_jabatan)]])
			->all();
	}

	/**
	 * The requester's node a PTK for [seat] is filed from: the nearest node above the seat that [nik] holds today with
	 * allow_request_ptk = 1 (the seat is always below one of them, see vacantNodes). Null when none.
	 */
	private function requesterNodeFor(string $nik, int $seat): ?int
	{
		$held = collect($this->heldNodes($nik))->filter(fn($n) => (int)$n->allow_request_ptk === 1)->pluck('id')->map(fn($id) => (int)$id)->all();
		$nodes = $this->structureNodes();
		for ($id = $nodes[$seat]['parent'] ?? null, $i = 0; $id !== null && $i < 50; $id = $nodes[$id]['parent'] ?? null, $i++) {
			if (in_array($id, $held, true)) return $id;
		}
		return null;
	}

	/**
	 * Who approves a PTK: walk up id_so_detail from the requester's node [requester_node] and take the nearest holders whose
	 * node is [levels_above] grade-group letters or more above the requester's node, until [count] people (the requester's
	 * company rule, TalentRequestRuleModel). Fewer when fewer exist; empty when none (saveTalentRequest then refuses the PTK).
	 * The choosing itself is TalentRequestApproverPicker (no database). One entry per NIK, nearest first; the requester is
	 * never their own approver.
	 *
	 * @return array<int, array{nik: string, id_so_detail: int}>
	 */
	private function talentRequestApprovers(int $requester_node, string $requester_nik, int $count, int $levels_above): array
	{
		$hr_trn = resolve('db_prefix') . resolve('db_hr_transaksi');
		$today = Carbon::now(resolve('app_timezone'))->toDateString();
		$nodes = $this->structureNodes();

		$ids = [];
		for ($id = $nodes[$requester_node]['parent'] ?? null, $i = 0; $id !== null && $i < 50; $id = $nodes[$id]['parent'] ?? null, $i++) {
			$ids[] = $id;
		}
		$holders = $ids ? DB::table("{$hr_trn}trn_struktur_organisasi")->whereIn('id_so_detail', $ids)
			->where('start_date', '<=', $today)->where(fn($q) => $q->whereNull('end_date')->orWhere('end_date', '>', $today))
			->where('nik', '!=', $requester_nik)->orderBy('nik')->get(['nik', 'id_so_detail'])->groupBy('id_so_detail') : collect();

		$chain = array_map(fn($id) => [
			'id' => $id,
			'grup' => $nodes[$id]['grup'] ?? '',
			'holders' => $holders->get($id, collect())->pluck('nik')->map(fn($n) => (string)$n)->all(),
		], $ids);

		return TalentRequestApproverPicker::pick($nodes[$requester_node]['grup'] ?? '', $chain, $count, $levels_above);
	}

	private function loadTalentRequest(string $kode): TrnTalentRequestModel
	{
		return TrnTalentRequestModel::with(self::TALENT_REQUEST_RELATIONS)->findOrFail($kode);
	}

	/**
	 * Approve (this person's own approver row) or cancel (the whole PTK) while the PTK is pending.
	 * The PTK row is locked first, so approvals and cancels on the same PTK run one after another and
	 * cannot both win (for example a cancel and the second approval at the same time).
	 */
	private function decideTalentRequest(string $kode, string $nik, string $to)
	{
		$failed = DB::transaction(function () use ($kode, $nik, $to) {
			$ptk = TrnTalentRequestModel::lockForUpdate()->find($kode);
			if (!$ptk) return [__('domain.ptk_not_found_0c7986'), 404];

			$mine = $ptk->approvers->firstWhere('nik', $nik);
			if (!$mine) return [__('domain.you_are_not_an_approver_of_this_ptk_c55dbf'), 403];
			if ($ptk->state !== 'pending') return [__('domain.ptk_is_already_value_78df61', ['arg1' => ($ptk->state)]), 409];

			$now = Carbon::now(resolve('app_timezone'));
			if ($to === 'approved') {
				if ($mine->approved_at !== null) return [__('domain.you_have_already_approved_this_ptk_6e436d'), 409];
				$mine->update(['approved_at' => $now, 'updated_by' => $nik]);
			} else {
				$ptk->update(['canceled_by' => $nik, 'canceled_at' => $now, 'updated_by' => $nik]);
			}
			return null;
		});
		if ($failed) return $this->jsonFalse($failed[0], $failed[1]);

		$ptk = $this->loadTalentRequest($kode);
		$notify = app(TalentRequestNotificationService::class);
		if ($to === 'canceled') $notify->canceled($ptk, $nik);
		elseif ($ptk->state === 'approved') $notify->fullyApproved($ptk, $nik);
		else $notify->approved($ptk, $nik);

		$res['message'] = $to === 'approved' ? __('domain.ptk_approved_successfully_9d8ead') : __('domain.ptk_canceled_successfully_4927cd');
		$res['data'] = [...$this->talentRequestRow($ptk, $nik), ...$this->talentRequestRecruitment($ptk->kode)];
		return $this->jsonTrue($res);
	}

	/** Department, location and job position come from the structure position, not from the PTK table. [nik] is the user reading it. */
	/** Names of the recruitment stages (trn_candidate.tahap) and steps (trn_candidate_step.tahapan) of api-portal-recruitment. */
	private const RECRUITMENT_STAGES = [
		'screening' => 'Screening', 'user_review' => 'User review', 'interview' => 'Interview', 'test' => 'Test',
		'technical_test' => 'Technical test', 'psychotest' => 'Psychotest', 'document_administration' => 'Document administration',
		'offering' => 'Offering', 'mcu' => 'MCU', 'onboarding' => 'Onboarding', 'hired' => 'Hired', 'closed' => 'Closed',
	];

	/**
	 * The recruitment side of a PTK (api-portal-recruitment, talent_recruitment), for its detail in MSS:
	 * - recruiter: the HR recruiter assigned to the PTK's vacancy (trn_job_vacancy.nik_recruiter), null until assigned
	 * - kandidat: the candidates processed for it (trn_candidate), newest first, with only their name and progress: tahap (the
	 *   stage the portal keeps in trn_candidate.tahap: screening .. hired, or closed), status_rekrutmen (in_process, completed,
	 *   failed, withdrawn), tahap_at, and the steps chosen for them (trn_candidate_step, in order, hasil passed / failed / null).
	 *   No contact data: the PTK detail is read by its requester and approvers.
	 */
	private function talentRequestRecruitment(string $kode): array
	{
		$db = resolve('db_prefix') . resolve('db_talent_recruitment');
		$label = fn(?string $v) => $v === null ? null : (self::RECRUITMENT_STAGES[$v] ?? ucfirst(str_replace('_', ' ', $v)));

		$vacancy = DB::table("{$db}trn_job_vacancy")->where('kode_talent_request', $kode)->first(['nik_recruiter', 'assigned_at', 'job_id']);
		$recruiter = $vacancy?->nik_recruiter ? [
			"nik" => (string)$vacancy->nik_recruiter,
			"nama" => BiodataModel::where('nik', $vacancy->nik_recruiter)->value('nama'),
			"assigned_at" => $vacancy->assigned_at,
			"job_id" => $vacancy->job_id,
		] : null;

		$candidates = DB::table("{$db}trn_candidate")->where('kode_talent_request', $kode)->orderByDesc('created_at')
			->get(['kode', 'nama_depan', 'nama_belakang', 'tahap', 'tahap_at', 'status_rekrutmen', 'created_at']);
		$steps = $candidates->isEmpty() ? collect() : DB::table("{$db}trn_candidate_step")
			->whereIn('kode_candidate', $candidates->pluck('kode')->all())->orderBy('urutan')
			->get(['kode_candidate', 'tahapan', 'hasil'])->groupBy('kode_candidate');

		return [
			"recruiter" => $recruiter,
			"kandidat" => $candidates->map(fn($c) => [
				"kode" => $c->kode,
				"nama" => trim($c->nama_depan . ' ' . $c->nama_belakang),
				"tahap" => $c->tahap,
				"tahap_label" => $label($c->tahap),
				"tahap_at" => $c->tahap_at,
				"status_rekrutmen" => $c->status_rekrutmen,
				"steps" => ($steps[$c->kode] ?? collect())->map(fn($s) => ["tahapan" => $s->tahapan, "label" => $label($s->tahapan), "hasil" => $s->hasil])->values(),
				"created_at" => $c->created_at,
			])->values(),
		];
	}

	private function talentRequestRow(TrnTalentRequestModel $ptk, string $nik): array
	{
		$pick = fn($row) => $row ? ["kode" => $row->kode, "nama" => $row->nama] : null;
		$time = fn($value) => $value?->format('Y-m-d H:i:s');

		$mine = $ptk->approvers->firstWhere('nik', $nik);
		$pending = $ptk->state === 'pending';

		return [
			"kode" => $ptk->kode,
			"id_struktur_organisasi_detail" => (int)$ptk->id_struktur_organisasi_detail,
			"department" => $pick($ptk->department),
			"lokasi" => $pick($ptk->lokasi),
			// the position of the PTK's node; an older PTK outside the structure may have only the typed name
			"posisi" => $ptk->posisi ? ["kode" => $ptk->posisi->kode, "nama" => $ptk->struktur_organisasi_detail?->alias ?: $ptk->posisi->nama] : ($ptk->posisi_magang ? ["kode" => null, "nama" => $ptk->posisi_magang] : null),
			"tanggal_dibutuhkan" => $ptk->tanggal_dibutuhkan?->format('Y-m-d'),
			"kategori_kebutuhan" => $ptk->kategori_kebutuhan,
			"alasan_permohonan" => $ptk->alasan_permohonan,
			"jumlah_kebutuhan" => $ptk->jumlah_kebutuhan,
			// check_so of the kind of hire: false = outside the structure budget, posisi is the position picked below the requester
			"check_so" => (bool)($ptk->tipe_karyawan->check_so ?? true),
			"posisi_magang" => $ptk->posisi_magang,
			// the replaced person's company for a replacement; null for a new seat (chosen at the offering)
			"perusahaan" => $pick($ptk->perusahaan),
			// Form PTK A: request details
			"tipe_karyawan" => $ptk->kode_tipe_karyawan ? ["kode" => $ptk->kode_tipe_karyawan, "nama" => $ptk->tipe_karyawan ? ucwords(strtolower($ptk->tipe_karyawan->nama)) : null] : null,
			"durasi_bulan" => $ptk->durasi_bulan,
			"alasan_kebutuhan" => $ptk->alasan_kebutuhan,
			"digantikan" => $ptk->nik_digantikan ? ["nik" => $ptk->nik_digantikan, "nama" => $ptk->digantikan_biodata?->nama] : null,
			"keterangan_penggantian" => $ptk->keterangan_penggantian,
			"tanggal_terakhir_bekerja" => $ptk->tanggal_terakhir_bekerja?->format('Y-m-d'),
			"is_dianggarkan" => $ptk->is_dianggarkan,
			"is_rahasia" => (bool)$ptk->is_rahasia,
			"is_diiklankan" => (bool)$ptk->is_diiklankan,
			// B. Scope of work, C. Competencies
			"deskripsi_pekerjaan" => $ptk->deskripsi_pekerjaan,
			"kompetensi_wajib" => $ptk->kompetensi_wajib,
			"kompetensi_tambahan" => $ptk->kompetensi_tambahan,
			"pendidikan_minimum" => $ptk->pendidikan_minimum,
			"jurusan" => $ptk->jurusan,
			"pengalaman_minimum_tahun" => $ptk->pengalaman_minimum_tahun,
			"status_pernikahan" => $ptk->status_pernikahan,
			"usia_min" => $ptk->usia_min,
			"usia_maks" => $ptk->usia_maks,
			"bahasa" => $ptk->bahasa->map(fn($b) => ["bahasa" => $b->bahasa, "level_tertulis" => $b->level_tertulis, "level_lisan" => $b->level_lisan])->values(),
			"preferensi_industri" => $ptk->preferensi_industri,
			"preferensi_wilayah" => $ptk->preferensi_wilayah,
			"preferensi_perusahaan_universitas" => $ptk->preferensi_perusahaan_universitas,
			"informasi_lain" => $ptk->informasi_lain,
			"aktif" => $ptk->aktif,
			"state" => $ptk->state,
			"approvals" => ["approved" => $ptk->approvalCount(), "required" => $ptk->requiredApprovals()],
			"approvers" => $ptk->approvers->map(fn($approver) => [
				"nik" => $approver->nik,
				"nama" => $approver->biodata?->nama,
				"id_struktur_organisasi_detail" => (int)$approver->id_struktur_organisasi_detail,
				"posisi" => $pick($approver->struktur_organisasi_detail?->trn_posisi?->posisi),
				"approved_at" => $time($approver->approved_at),
				"is_me" => $approver->nik === $nik,
			])->values(),
			"canceled_by" => $ptk->canceled_by,
			"canceled_by_nama" => $ptk->canceled_by_biodata?->nama,
			"canceled_at" => $time($ptk->canceled_at),
			// the recruiter's cancel in HRIS has a reason; an approver's here has none
			"alasan_cancel" => $ptk->kode_alasan_cancel === null ? null
				: DB::table(resolve('db_prefix') . resolve('db_talent_recruitment') . 'mst_alasan')->where('kode', $ptk->kode_alasan_cancel)->value('nama'),
			"catatan_cancel" => $ptk->catatan_cancel,
			"closed_at" => $time($ptk->closed_at),
			// OD's verification in HRIS after the approvals: a recruiter is assigned only once OD verified (state stays approved);
			// OD's reject cancels the PTK (state canceled, canceled_by = OD) and carries OD's reason here
			"od" => $ptk->odVerification(),
			"created_by" => $ptk->created_by,
			"created_by_nama" => $ptk->created_by_biodata?->nama,
			"created_by_posisi" => $pick($ptk->created_by_biodata?->riwayat_posisi?->trn_posisi?->posisi),
			"created_at" => $time($ptk->created_at),
			"my_role" => $mine ? 'approver' : ($ptk->created_by === $nik ? 'requester' : null),
			"can_approve" => $pending && $mine !== null && $mine->approved_at === null,
			"can_cancel" => $pending && $mine !== null,
		];
	}
}
