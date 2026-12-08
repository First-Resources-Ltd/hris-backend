<?php

namespace App\Http\Controllers;

use App\Http\Requests\PenilaianRequest;
use App\Http\Requests\TalentDevelopmentActualRequest;
use App\Http\Resources\TrnTalentDevelopmentActualResource;
use App\Http\Resources\TrnTalentDevelopmentResource;
use App\Models\BiodataModel;
use App\Models\Roles00TdModel;
use App\Models\TrnPenilaianModel;
use App\Models\TrnTalentDevelopmentActualFileModel;
use App\Models\TrnTalentDevelopmentActualModel;
use App\Models\TrnTalentDevelopmentModel;
use App\Models\TrnTalentDevelopmentTargetModel;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class TalentDevelopmentActualController extends BaseController
{
	public function index(Request $request)
	{
		$nik = (string)$this->getNik($request->bearerToken());

		$data = $this->actual_query($nik)->get();

		$res['data'] = $data->map(fn($value) => $this->actual_resource($value));
		$res['message'] = __('domain.successfully_retrieved_talent_development_actual_data_8799aa');
		return $this->jsonTrue($res);
	}

	public function show(Request $request, string $id)
	{
		$nik = (string)$this->getNik($request->bearerToken());

		$data = $this->actual_query($nik)->where('id', $id)->first();
		if (!$data) {
			$res["message"] = __('domain.talent_development_actual_not_found_91afee');
			$this->jsonFalse($res);
		}

		$res['data'] = $this->actual_resource($data);
		$res['message'] = __('domain.successfully_retrieved_talent_development_actual_data_8799aa');
		return $this->jsonTrue($res);
	}

	public function store(TalentDevelopmentActualRequest $request)
	{
		$input = $request->validated();
		$nik = (string)$this->getNik($request->bearerToken());

		$target = TrnTalentDevelopmentTargetModel::with('talentDevelopment')->find($input['talent_development_target_id']);
		if (!$this->can_access_td($nik, $target?->talentDevelopment)) {
			$res["message"] = __('domain.you_are_not_authorized_8cb51c');
			$this->jsonFalse($res, 403);
		}

		$dt_header = [
			'talent_development_target_id' => $input['talent_development_target_id'],
			'actual_date' => $input['actual_date'],
			'deskripsi' => $input['deskripsi'],
		];

		// Same as informance: re-sending an existing actual returns it without saving again
		$exists_actual = (!empty($input['id']) ? TrnTalentDevelopmentActualModel::find($input['id']) : null)
			?? TrnTalentDevelopmentActualModel::where($dt_header)->first();
		if ($exists_actual) {
			$res["data"] = $exists_actual->id;
			$res["message"] = __('domain.talent_development_actual_saved_successfully_e60c8a');
			return $this->jsonTrue($res);
		}

		try {
			DB::beginTransaction();

			// informance used generate_id_talent_development_actual(), which only exists in the old schema
			$actual = new TrnTalentDevelopmentActualModel();
			$actual->id = !empty($input['id']) ? $input['id'] : (string)Str::uuid();
			$actual->talent_development_target_id = $input['talent_development_target_id'];
			$actual->actual_date = $input['actual_date'];
			$actual->deskripsi = $input['deskripsi'];
			$actual->created_by = $nik;
			$actual->updated_by = $nik;
			$actual->save();

			foreach ($input['file_actual_base64'] as $file) {
				$actual_file = new TrnTalentDevelopmentActualFileModel();
				$actual_file->talent_development_actual_id = $actual->id;
				$actual_file->file_path = $this->validate_upload_path($file, $input['talent_development_target_id'], 'talent_development_actual');
				$actual_file->created_by = $nik;
				$actual_file->save();
			}

			DB::commit();
		} catch (\Throwable $th) {
			DB::rollBack();
			Log::error($th);
			$res["message"] = __('domain.failed_to_save_talent_development_actual_0c0ace');
			$this->jsonFalse($res);
		}

		$res["data"] = $actual->id;
		$res["message"] = __('domain.talent_development_actual_saved_successfully_e60c8a');
		return $this->jsonTrue($res);
	}

	public function penilaian(PenilaianRequest $request, string $talent_development_id)
	{
		$input = $request->validated();
		$nik = (string)$this->getNik($request->bearerToken());

		$td = TrnTalentDevelopmentModel::find($talent_development_id);

		// Same as informance: only the leader of the talent development (or roles 00) can give a score
		if ($nik === '' || (!$this->is_roles_00($nik) && $td->nik_leader !== $nik)) {
			$res["message"] = __('domain.you_are_not_authorized_8cb51c');
			$this->jsonFalse($res, 403);
		}

		$biodata = BiodataModel::with('riwayat_posisi.trn_posisi.posisi')->find($nik);
		if (!$biodata) {
			$res["message"] = __('domain.employee_not_found_with_nik_value_bdaec5', ['arg1' => ($nik)]);
			$this->jsonFalse($res);
		}

		$dt_penilaian = [
			'talent_development_id' => $td->id,
			'nilai' => $input['nilai'],
			'deskripsi' => (string)$input['deskripsi'],
			'actual_date' => $input['actual_date'],
			'creator_nik' => $nik,
			'creator_name' => Str::limit((string)$biodata->nama, 100, ''),
			'creator_position' => Str::limit((string)(\App\Support\PositionName::forNiks([$biodata->nik])[(string)$biodata->nik] ?? $biodata->riwayat_posisi?->trn_posisi?->posisi?->nama), 50, ''),
		];

		try {
			$penilaian = TrnPenilaianModel::where($dt_penilaian)->first();
			if (!$penilaian) {
				$penilaian = new TrnPenilaianModel();
				foreach ($dt_penilaian as $field => $value) {
					$penilaian->$field = $value;
				}
				$penilaian->save();
			}
		} catch (\Throwable $th) {
			// talent_development_nilai still has a FK to the old talent_acquisition.talent_development table,
			// so saving fails until the talent development id also exists there
			Log::error($th);
			$res["message"] = __('domain.failed_to_save_score_1c8a79');
			$this->jsonFalse($res);
		}

		$res["data"] = (string)$penilaian->id;
		$res["message"] = __('domain.score_saved_successfully_d20598');
		return $this->jsonTrue($res);
	}

	public function get_penilaian(Request $request, string $talent_development_id)
	{
		$nik = (string)$this->getNik($request->bearerToken());

		$td = TrnTalentDevelopmentModel::find($talent_development_id);
		if (!$this->can_access_td($nik, $td)) {
			$res["message"] = __('domain.talent_development_not_found_with_id_value_d9f760', ['arg1' => ($talent_development_id)]);
			$this->jsonFalse($res);
		}

		$res["data"] = TrnPenilaianModel::where('talent_development_id', $td->id)->get()->map(function ($item) {
			return [
				"id" => (string)$item->id,
				"talent_development_id" => $item->talent_development_id,
				"nilai" => (string)$item->nilai,
				"deskripsi" => $item->deskripsi,
				"actual_date" => $item->actual_date,
				"creator_nik" => $item->creator_nik,
				"creator_name" => $item->creator_name,
				"creator_position" => $item->creator_position,
			];
		});
		return $this->jsonTrue($res);
	}

	private function actual_query(string $nik): Builder
	{
		$builder = TrnTalentDevelopmentActualModel::with([
			'tdTargets.talentDevelopment' => fn($query) => $query->with(['leader', 'staff']),
			'tdActualFiles',
			'tdActualReviews' => function ($query) {
				$query->with(TalentDevelopmentActualReviewController::REVIEWER_RELATIONS)->orderBy('created_at', 'DESC');
			},
		]);

		if (!$this->is_roles_00($nik)) {
			$builder->whereHas('tdTargets.talentDevelopment', $this->accessible_td($nik));
		}

		return $builder;
	}

	/**
	 * informance returned empty leader/staff fields here; they are filled from the talent development.
	 */
	private function actual_resource(TrnTalentDevelopmentActualModel $actual): TrnTalentDevelopmentActualResource
	{
		$td = $actual->tdTargets?->talentDevelopment;
		return new TrnTalentDevelopmentActualResource($actual, $td?->nik_leader, $td?->leader?->nama, $td?->nik_staff, $td?->staff?->nama, $td?->id);
	}

	public function is_roles_00(string $nik): bool
	{
		return Roles00TdModel::where('nik', $nik)->exists();
	}

	/**
	 * whereHas constraint on trn_talent_development: the user is its leader or staff.
	 */
	public function accessible_td(string $nik): \Closure
	{
		return function ($query) use ($nik) {
			$query->where('nik_leader', $nik)->orWhere('nik_staff', $nik);
		};
	}

	public function can_access_td(string $nik, ?TrnTalentDevelopmentModel $td): bool
	{
		if (!$td || $nik === '') return false;
		if ($this->is_roles_00($nik)) return true;

		return in_array($nik, [(string)$td->nik_leader, (string)$td->nik_staff], true);
	}

	public function get_data_sync_td_new(Request $request, $ids, array $target_id = [], array $actual_id = [], array $review_id = [], array $penilaian_id = [], $last_sync = "")
	{
		// informance filtered on tgl_selesai, but that column does not exist in trn_talent_development
		$td = TrnTalentDevelopmentModel::with(['tdTargets.tdActuals.tdActualReviews', 'penilaian'])->whereHas('tdTargets', function ($query) use ($target_id) {
			$query->whereNotIn('id', $target_id);
		})->orWhereHas('tdTargets.tdActuals', function ($query) use ($actual_id) {
			$query->whereNotIn('id', $actual_id);
		})->orWhereHas('tdTargets.tdActuals.tdActualReviews', function ($query) use ($review_id) {
			$query->whereNotIn('id', $review_id);
		})->orWhereHas('penilaian', function ($query) use ($penilaian_id) {
			$query->whereNotIn('id', $penilaian_id);
		})->get();

		$tdIds = $td->pluck('id')->toArray();

		$ids = array_values(array_diff($ids, $tdIds));

		$data = $this->td_data($request, "", $ids, $last_sync);

		if (count($data) > 0) {
			$data = $data->map(fn ($value) => new TrnTalentDevelopmentResource($value));
		}

		if (is_array($data)) {
			return $data;
		}
		else {
			return $data->toArray();
		}
	}

	private function td_data(Request $request, string $id_job_history_staff = "", array $ids = [], string $last_sync = "")
	{
		$token = $request->bearerToken();
		$user_nik = $this->getNik($token);

		$roles_00 = Roles00TdModel::where('nik', $user_nik)->first();

		$builder = $this->td_builder($user_nik, $roles_00);

		if ($id_job_history_staff && $roles_00) {
			$builder = $builder->where('id_job_history_staff', $id_job_history_staff);
		}
		if (count($ids) > 0) {
			$builder = $builder->whereNotIn('id', $ids);
		}

		if (!empty($last_sync)) {
			$builder->where(function ($query) use ($last_sync) {
				$query->where('trn_talent_development.created_at', '>=', $last_sync)
					->orWhere('trn_talent_development.updated_at', '>=', $last_sync);
			})
				->orWhereHas('tdTargets', function ($query) use ($last_sync) {
					$query->where('trn_talent_development_target.created_at', '>=', $last_sync)
						->orWhere('trn_talent_development_target.updated_at', '>=', $last_sync);
				})
				->orWhereHas('tdTargets.tdActuals', function ($query) use ($last_sync) {
					$query->where('trn_talent_development_actual.created_at', '>=', $last_sync)
						->orWhere('trn_talent_development_actual.updated_at', '>=', $last_sync);
				})
				->orWhereHas('tdTargets.tdActuals.tdActualReviews', function ($query) use ($last_sync) {
					$query->where('trn_talent_development_actual_review.created_at', '>=', $last_sync)
						->orWhere('trn_talent_development_actual_review.updated_at', '>=', $last_sync);
				});
		}

		$data = $builder->groupBy('trn_talent_development.id')->get();

		return $data;
	}

	private function td_builder($user_nik, $roles_00)
	{
		$tdTargets = function ($query) {
			$query->with(['tdActuals' => function ($query) {
				$query->with([
					'tdActualReviews' => function ($query) {
						$query->with('created_nik')->orderBy('created_at', 'DESC');
					},
					'created_nik'
				]);
			}]);
		};

		// informance filtered on tgl_selesai, but that column does not exist in trn_talent_development
		if ($roles_00) {
			$builder = TrnTalentDevelopmentModel::withJobAtRegistration()->with([
				'tdTargets' => $tdTargets,
			]);
		} else {
			$builder = TrnTalentDevelopmentModel::withJobAtRegistration()->with([
				'tdTargets' => $tdTargets,
			])
				->where(function ($query) use ($user_nik) {
					$query->where('nik_leader', $user_nik)
						->orWhere('nik_staff', $user_nik);
				});
		}

		$builder = $builder->whereNull('canceled_at');

		return $builder;
	}

	// ---------------------------------------------------------------------------------------------
	// Online mode (informance V1: GET talent_development, talent_development_target_by_nik,
	// talent_development_actual_new, talent_development_actual_by_target_id, penilaian/{id}).
	// Visible talent developments: the user is mentee (staff) or mentor (leader), plus those of subordinates
	// in the user's branch (view only). roles_00_td gives nothing extra here (only in sync).
	// judul, angkatan, tgl_mulai, tgl_selesai (talent development) and nama_kompetensi, quantity, uom
	// (target) have no column yet; they are read when the column exists and go out as null until then.
	// ---------------------------------------------------------------------------------------------

	/**
	 * GET /talent_development — every visible talent development, with ratings, targets and their entries
	 * nested. Ratings and entries newest first.
	 */
	public function talent_development(Request $request)
	{
		$user_nik = (string)$this->getNik($request->bearerToken());

		$data = $this->with_entries($this->visible_td_builder($user_nik)->with('penilaian'))->map(function ($td) {
			$header = $this->td_header($td);

			return [
				"id" => $header["id"],
				"judul" => (string)$td->judul,
				"angkatan" => $this->null_if_empty($td->angkatan),
				"tgl_mulai" => $this->null_if_empty($td->tgl_mulai),
				"tgl_selesai" => $this->null_if_empty($td->tgl_selesai),
				"deskripsi" => $this->null_if_empty($header["deskripsi"]),
				"nik_staff" => $header["nik_staff"],
				"nama_staff" => $header["nama_staff"],
				"jabatan_staff" => $this->null_if_empty($header["jabatan_staff"]),
				"nik_leader" => $header["nik_leader"],
				"nama_leader" => $header["nama_leader"],
				"penilaian" => $td->penilaian->sortByDesc('actual_date')->map(fn($p) => $this->penilaian_row($p))->values(),
				"talent_development_targets" => $td->tdTargets->map(fn($target) => $this->td_target_item($td, $target))->values(),
			];
		})->values();

		return $this->jsonTrue(["data" => $data, "message" => __('domain.get_talent_development_successfully_d2b12d')]);
	}

	/**
	 * GET /talent_development_target_by_nik?nik= — targets of the talent developments where [nik] (default: the
	 * user) is mentee or mentor, each as in GET /talent_development plus its talent_development_id. [nik] must
	 * be the user, a subordinate in their branch, or anyone for super admin (roles_00_employee); otherwise 403.
	 */
	public function td_target_nik(Request $request)
	{
		$user_nik = (string)$this->getNik($request->bearerToken());
		$nik = (string)($request->query('nik') ?: $user_nik);
		if (!$this->can_see_employee($user_nik, $nik)) return $this->jsonFalse(__('domain.employee_is_not_your_team_member_0c61c9'), 403);

		$data = $this->with_entries($this->td_builder($nik, null))->flatMap(fn($td) => $td->tdTargets->map(
			fn($target) => ["talent_development_id" => (string)$td->id] + $this->td_target_item($td, $target)
		))->values();

		return $this->jsonTrue(["data" => $data, "message" => __('domain.get_talent_development_target_successfully_b820f4')]);
	}

	/**
	 * Talent developments the user may open online: mentee (staff) or mentor (leader), or the mentee is a
	 * subordinate in the user's branch (view only).
	 */
	private function visible_td_builder(string $user_nik)
	{
		$subordinates = $this->subordinate_niks($user_nik);

		// td_builder with roles_00 = every talent development; the visibility rule is added here instead
		return $this->td_builder($user_nik, true)->where(function ($query) use ($user_nik, $subordinates) {
			$query->where('nik_leader', $user_nik)
				->orWhere('nik_staff', $user_nik)
				->orWhereIn('nik_staff', $subordinates);
		});
	}

	/** The talent development is one the user may open online (GET above); also the rule for reviewing its entries. */
	public function can_view_td(string $user_nik, ?string $td_id): bool
	{
		return $td_id !== null && $this->visible_td_builder($user_nik)->whereKey($td_id)->exists();
	}

	/** Runs the builder with everything td_target_item needs. */
	private function with_entries($builder)
	{
		return $builder->get()->loadMissing([
			'tdTargets.tdActuals.tdActualFiles',
			'tdTargets.tdActuals.created_nik',
			'tdTargets.tdActuals.tdActualReviews.created_nik',
		]);
	}

	/** One target as GET /talent_development and GET /talent_development_target_by_nik send it; entries newest first. */
	private function td_target_item($td, $target): array
	{
		return [
			"id" => (string)$target->id,
			"target" => (string)$target->target,
			"nama_kompetensi" => $this->null_if_empty($target->nama_kompetensi),
			"quantity" => $this->null_if_empty($target->quantity),
			"uom" => $this->null_if_empty($target->uom),
			"periode" => (string)$target->periode,
			"due_date" => $this->null_if_empty($target->due_date),
			"talent_development_actuals" => $this->newest_first($target->tdActuals)->map(fn($actual) => $this->td_actual_row($actual, $td, $target)),
		];
	}

	/** GET /talent_development_actual_new?page=&limit= — entries of every visible talent development, newest first. */
	public function td_actual_new(Request $request)
	{
		$user_nik = (string)$this->getNik($request->bearerToken());
		$page = max(1, (int)$request->query('page', 1));
		$limit = min(500, max(1, (int)$request->query('limit', 10)));

		$tds = $this->with_entries($this->visible_td_builder($user_nik));

		// [actual, td, target] so only the requested page is built into rows.
		$entries = $tds->flatMap(fn($td) => $td->tdTargets->flatMap(
			fn($target) => $target->tdActuals->map(fn($actual) => [$actual, $td, $target])
		))->sortByDesc(fn($entry) => $this->entry_sort_key($entry[0]))->values();

		$paginate = new LengthAwarePaginator($entries->forPage($page, $limit)->values(), $entries->count(), $limit, $page, [
			'path' => $request->url(),
			'query' => $request->query(),
		]);

		return $this->jsonTrue([
			"data" => $paginate->getCollection()->map(fn($entry) => $this->td_actual_row(...$entry))->toArray(),
			"next_page_url" => $paginate->nextPageUrl(),
			"total_data" => $entries->count(),
			"message" => __('domain.get_talent_development_actual_successfully_d943b6'),
		]);
	}

	/** GET /talent_development_actual_by_target_id?id= — entries of one target, newest first. 403 when its talent development is not visible. */
	public function td_actual_by_target_id(Request $request)
	{
		$id = (string)$request->query('id', '');
		if ($id === '') return $this->jsonFalse(__('domain.the_id_field_is_required_87ad5e'));

		$user_nik = (string)$this->getNik($request->bearerToken());
		$td = $this->visible_td_builder($user_nik)->whereHas('tdTargets', fn($q) => $q->where('id', $id))->first();
		if (!$td) {
			if (!TrnTalentDevelopmentTargetModel::whereKey($id)->exists()) return $this->jsonFalse(__('domain.talent_development_target_value_not_found_5a6b96', ['arg1' => ($id)]), 404);
			return $this->jsonFalse(__('domain.you_can_t_see_talent_development_target_value_156c4c', ['arg1' => ($id)]), 403);
		}

		$td->loadMissing([
			'tdTargets.tdActuals.tdActualFiles',
			'tdTargets.tdActuals.created_nik',
			'tdTargets.tdActuals.tdActualReviews.created_nik',
		]);
		$target = $td->tdTargets->firstWhere('id', $id);
		$data = $this->newest_first($target->tdActuals)->map(fn($actual) => $this->td_actual_row($actual, $td, $target));

		return $this->jsonTrue(["data" => $data, "message" => __('domain.get_talent_development_actual_successfully_d943b6')]);
	}

	/**
	 * GET /talent_development_actual_photo/{id}/{index} — photo number {index} (from 1) of an entry, the target
	 * of its photo_urls. 403 when its talent development is not visible.
	 */
	public function td_actual_photo(Request $request, string $id, int $index)
	{
		$actual = TrnTalentDevelopmentActualModel::with(['tdTargets', 'tdActualFiles'])->find($id);
		if (!$actual || !$actual->tdTargets) return $this->jsonFalse(__('domain.talent_development_actual_value_not_found_c05664', ['arg1' => ($id)]), 404);

		$user_nik = (string)$this->getNik($request->bearerToken());
		if (!$this->can_view_td($user_nik, $actual->tdTargets->talent_development_id)) {
			return $this->jsonFalse(__('domain.you_can_t_see_talent_development_actual_value_807981', ['arg1' => ($id)]), 403);
		}

		$file = $this->photo_files($actual)->get($index - 1);
		if (!$file || !file_exists($file->file_path)) return $this->jsonFalse(__('domain.photo_value_of_talent_development_actual_value_not_found_7f9da4', ['arg1' => ($index), 'arg2' => ($id)]), 404);

		return response()->file($file->file_path);
	}

	/** GET /penilaian/{id} — ratings of one talent development, newest first. 403 when it is not visible. */
	public function get_penilaian_by_id(Request $request, $id)
	{
		$user_nik = (string)$this->getNik($request->bearerToken());
		$td = $this->visible_td_builder($user_nik)->with('penilaian')->whereKey($id)->first();
		if (!$td) {
			if (!TrnTalentDevelopmentModel::whereKey($id)->exists()) return $this->jsonFalse(__('domain.talent_development_value_not_found_a18a9b', ['arg1' => ($id)]), 404);
			return $this->jsonFalse(__('domain.you_can_t_see_talent_development_value_0c13c2', ['arg1' => ($id)]), 403);
		}

		$data = $td->penilaian->sortByDesc('actual_date')->map(fn($p) => $this->penilaian_row($p))->values();
		return $this->jsonTrue(["data" => $data, "message" => __('domain.get_penilaian_successfully_151031')]);
	}

	/** Entries newest first: by actual_date, then by last change. */
	private function newest_first($actuals)
	{
		return $actuals->sortByDesc(fn($actual) => $this->entry_sort_key($actual))->values();
	}

	private function entry_sort_key($actual): string
	{
		return $actual->actual_date . ' ' . ($actual->updated_at ?? $actual->created_at);
	}

	/** The entry's photos in a fixed order, so photo_urls[i] and talent_development_actual_photo/{id}/{i + 1} match. */
	private function photo_files($actual)
	{
		return $actual->tdActualFiles->sortBy(fn($file) => $file->getKey())->values();
	}

	private function td_header($td): array
	{
		return [
			"id" => (string)$td->id,
			"nik_leader" => (string)($td->leader_job->nik ?? $td->nik_leader ?? ""),
			"jabatan_leader" => (string)($td->leader_job->nama_jabatan ?? ""),
			"nama_leader" => (string)($td->leader_job->nama ?? ""),
			"nik_staff" => (string)($td->staff_job->nik ?? $td->nik_staff ?? ""),
			"jabatan_staff" => (string)($td->staff_job->nama_jabatan ?? ""),
			"nama_staff" => (string)($td->staff_job->nama ?? ""),
			"deskripsi" => (string)($td->deskripsi ?? ""),
		];
	}

	/**
	 * One entry, the same shape as an IDP entry with the talent development names (talent_development_id,
	 * talent_development_target_id, deskripsi as sent by POST /talent_development_actual). created_by decides
	 * "mine"; review is one of the quality texts, or null / "Empty" for a comment only.
	 */
	private function td_actual_row($actual, $td, $target): array
	{
		return [
			"id" => (string)$actual->id,
			"talent_development_id" => (string)$td->id,
			"talent_development_target_id" => (string)$target->id,
			"actual_date" => (string)$actual->actual_date,
			"deskripsi" => (string)$actual->deskripsi,
			"created_by" => (string)$actual->created_by,
			"creator_name" => (string)($actual->created_nik->nama ?? ""),
			"photo_urls" => $this->photo_files($actual)->keys()
				->map(fn($i) => route('talent_development_actual_photo', ['id' => $actual->id, 'index' => $i + 1]))->values(),
			"talent_development_actual_reviews" => $actual->tdActualReviews->map(fn($review) => $this->actual_review_row($review))->values(),
		];
	}

	/** One saved entry in the GET shape, for the answer of POST /talent_development_actual. */
	public function entry(TrnTalentDevelopmentActualModel $actual): array
	{
		$actual->load([
			'tdTargets.talentDevelopment',
			'tdActualFiles',
			'created_nik',
			'tdActualReviews' => fn($query) => $query->with('created_nik')->orderBy('created_at', 'DESC'),
		]);

		return $this->td_actual_row($actual, $actual->tdTargets->talentDevelopment, $actual->tdTargets);
	}

	/** One rating (penilaian[] of GET /talent_development, GET /penilaian/{id} and the answer of POST /penilaian/{id}); nilai is 1-5 stars. */
	public function penilaian_row($p): array
	{
		return [
			"id" => (string)$p->id,
			"nilai" => (int)$p->nilai,
			"deskripsi" => $this->null_if_empty($p->deskripsi),
			"actual_date" => (string)$p->actual_date,
			"creator_nik" => (string)$p->creator_nik,
			"creator_name" => (string)$p->creator_name,
			"creator_position" => $this->null_if_empty($p->creator_position),
		];
	}

	public function storageData($ids, $count = true)
	{
		if ($count) {
			$data = 0;
		}
		else {
			$data = [];
		}

		if (count($ids) > 0) {
			foreach ($ids as $id) {

				$td_file = TrnTalentDevelopmentActualFileModel::where('talent_development_actual_id', $id)->get();

				if ($td_file) {
					if ($count) {
						foreach ($td_file as $file) {
							if (file_exists($file->file_path)) {
								$data += 1;
							}
						}
					}
					else {
						$image = [];
						foreach ($td_file as $file) {
							if (file_exists($file->file_path)) {
								$image[] = base64_encode(file_get_contents($file->file_path));
							}
						}

						$data[] = [
							"id" => $id,
							"image_base64" => $image
						];
					}
				}
			}
		}

		return $data;
	}

}
