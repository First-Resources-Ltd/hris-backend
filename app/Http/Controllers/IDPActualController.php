<?php

namespace App\Http\Controllers;

use App\Http\Resources\TrnIDPResource;
use App\Models\Roles00IDPModel;
use App\Models\TrnIDPActualFileModel;
use App\Models\TrnIDPActualModel;
use App\Models\TrnIDPModel;
use App\Models\TrnIDPTargetModel;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class IDPActualController extends BaseController
{
	public function index(Request $request)
	{
		$nik = (string)$this->getNik($request->bearerToken());

		$data = $this->actual_query($nik)->orderBy('actual_date')->get();

		$res['data'] = $data->map(fn($value) => $this->actual_resource($value));
		$res['message'] = __('domain.successfully_retrieved_idp_actual_data_b4b061');
		return $this->jsonTrue($res);
	}

	public function show(Request $request, string $id)
	{
		$nik = (string)$this->getNik($request->bearerToken());

		$data = $this->actual_query($nik)->where('id', $id)->first();
		if (!$data) $this->jsonFalse(__('domain.idp_actual_value_not_found_878d79', ['arg1' => ($id)]));

		$res['data'] = $this->actual_resource($data);
		$res['message'] = __('domain.successfully_retrieved_idp_actual_data_b4b061');
		return $this->jsonTrue($res);
	}

	public function store(IdpActualRequest $request)
	{
		$input = $request->validated();
		$nik = (string)$this->getNik($request->bearerToken());

		$target = TrnIDPTargetModel::with('idp')->find($input['idp_target_id']);
		if (!$this->can_access_target($nik, $target)) $this->jsonFalse(__('domain.you_can_t_input_other_idp_actual_6b8d0b'), 403);

		try {
			DB::beginTransaction();

			$actual = $this->save_actual($request, $input, $nik);
			$this->save_actual_files($input, $actual->id, $nik);

			DB::commit();
		} catch (\Throwable $th) {
			DB::rollBack();
			$msg = __('domain.failed_to_save_idp_actual_value_45767b', ['arg1' => ($th->getMessage())]);
			Log::error($msg);
			$this->jsonFalse($msg, 401);
		}

		$res['data'] = $actual->id;
		$res['message'] = __('domain.idp_actual_saved_successfully_ba4007');
		return $this->jsonTrue($res);
	}

	/**
	 * Same upsert as informance: an actual with the same id, or else the same target/date/keterangan,
	 * is updated instead of inserted, so a re-sent offline record does not create a duplicate.
	 */
	private function save_actual(Request $request, array $input, string $nik): TrnIDPActualModel
	{
		$dt_header = [
			'idp_target_id' => $input['idp_target_id'],
			'actual_date' => $input['actual_date'],
			'actual_value' => 1,
			'keterangan_actual' => $input['keterangan_actual'],
		];

		$actual = (!empty($input['id']) ? TrnIDPActualModel::find($input['id']) : null)
			?? TrnIDPActualModel::where($dt_header)->first();

		if ($actual) {
			$actual->fill($dt_header + ['updated_by' => $nik, 'last_ip_address' => $request->ip()])->save();
			return $actual;
		}

		$actual = new TrnIDPActualModel($dt_header + ['created_by' => $nik, 'last_ip_address' => $request->ip()]);
		$actual->id = !empty($input['id']) ? $input['id'] : (string)Str::uuid();
		$actual->save();

		return $actual;
	}

	private function save_actual_files(array $input, string $actual_id, string $nik): void
	{
		TrnIDPActualFileModel::where('idp_actual_id', $actual_id)->delete();

		foreach ($input['file_actual_base64'] as $file) {
			$actual_file = new TrnIDPActualFileModel();
			$actual_file->idp_actual_id = $actual_id;
			$actual_file->file_path = $this->validate_upload_path($file, $input['idp_target_id'], 'idp_actual');
			$actual_file->created_at = now();
			$actual_file->created_by = $nik;
			$actual_file->save();
		}
	}

	private function actual_query(string $nik): Builder
	{
		$builder = TrnIDPActualModel::with([
			'idpTarget.idp',
			'idpActualFiles',
			'idpActualReviews' => function ($query) {
				$query->with(IDPActualReviewController::REVIEWER_RELATIONS)->orderBy('created_at', 'DESC');
			},
		]);

		if (!$this->is_roles_00($nik)) {
			$builder->whereHas('idpTarget', $this->accessible_target($nik));
		}

		return $builder;
	}

	private function actual_resource(TrnIDPActualModel $actual): TrnIDPActualResource
	{
		$idp = $actual->idpTarget?->idp;
		return new TrnIDPActualResource($actual, $idp?->nik_leader, $idp?->nik_staff, $actual->idpTarget?->nik_pic);
	}

	public function is_roles_00(string $nik): bool
	{
		return Roles00IDPModel::where('nik', $nik)->exists();
	}

	/**
	 * whereHas constraint on trn_idp_target: the user is the target's PIC or the IDP's leader/staff.
	 */
	public function accessible_target(string $nik): \Closure
	{
		return function ($query) use ($nik) {
			$query->where('nik_pic', $nik)
				->orWhereHas('idp', function ($query) use ($nik) {
					$query->where('nik_leader', $nik)->orWhere('nik_staff', $nik);
				});
		};
	}

	/**
	 * informance checked the same leader/staff/PIC rule, but its jsonFalseNew did not stop the request.
	 */
	public function can_access_target(string $nik, ?TrnIDPTargetModel $target): bool
	{
		if (!$target || $nik === '') return false;
		if ($this->is_roles_00($nik)) return true;

		return in_array($nik, [
			(string)$target->idp?->nik_staff,
			(string)$target->idp?->nik_leader,
			(string)$target->nik_pic,
		], true);
	}

	public function idp_data(Request $request, string $id_job_history_staff = "", array $ids = [], string $last_sync = "")
	{
		$token = $request->bearerToken();
		$user_nik = $this->getNik($token);

		$roles_00 = Roles00IDPModel::where('nik', $user_nik)->first();

		$builder = $this->idp_builder($user_nik, $roles_00);

		if ($id_job_history_staff && !$roles_00) {
			$builder = $builder->where('id_job_history_staff', $id_job_history_staff);
		}
		if (count($ids) > 0) {
			$builder = $builder->whereNotIn('id', $ids);
		}

		if (!empty($last_sync)) {
			$builder->where(function ($query) use ($last_sync) {
				$query->where('trn_idp.created_at', '>=', $last_sync)
					->orWhere('trn_idp.updated_at', '>=', $last_sync);
			})
				->orWhereHas('idpTargets', function ($query) use ($last_sync) {
					$query->where('trn_idp_target.created_at', '>=', $last_sync)
						->orWhere('trn_idp_target.updated_at', '>=', $last_sync);
				})
				->orWhereHas('idpTargets.idpActuals', function ($query) use ($last_sync) {
					$query->where('trn_idp_actual.created_at', '>=', $last_sync)
						->orWhere('trn_idp_actual.updated_at', '>=', $last_sync);
				})
				->orWhereHas('idpTargets.idpActuals.idpActualReviews', function ($query) use ($last_sync) {
					$query->where('trn_idp_actual_review.created_at', '>=', $last_sync)
						->orWhere('trn_idp_actual_review.updated_at', '>=', $last_sync);
				});
		}

		$data = $builder->orderBy('tgl_mulai')->groupBy('trn_idp.id')->get();
		return $data;
	}

	public function get_data_sync_idp_new(Request $request, array $ids, array $target_id = [], array $actual_id = [], array $review_id = [], string $last_sync = ""): array
	{
		$idp = TrnIDPModel::with('idpTargets.idpActuals.idpActualReviews')->whereHas('idpTargets', function ($query) use ($target_id) {
			$query->whereNotIn('id', $target_id);
		})->orWhereHas('idpTargets.idpActuals', function ($query) use ($actual_id) {
			$query->whereNotIn('id', $actual_id);
		})->orWhereHas('idpTargets.idpActuals.idpActualReviews', function ($query) use ($review_id) {
			$query->whereNotIn('id', $review_id);
		})->get();

		$idp = $idp->filter(function ($item) {
			return Carbon::parse($item->tgl_selesai)->gte(Carbon::today());
		})->values();

		$idpIds = $idp->pluck('id')->toArray();

		$ids = array_values(array_diff($ids, $idpIds));

		$self = new self();
		$data = $self->idp_data($request, "", $ids, $last_sync);
		if (count($data) > 0) {
			$data = $data->map(fn($value) => new TrnIDPResource($value));
		}

		if (is_array($data)) {
			return $data;
		} else {
			return $data->toArray();
		}
	}

	// ---------------------------------------------------------------------------------------------
	// Online mode (informance V1: GET idp, idp_target_by_nik, idp_actual_new, idp_actual_by_target_id).
	// Visible IDPs: the user is mentee (staff), mentor (leader) or PIC of a target, plus the IDPs of
	// subordinates in the user's branch (view only). roles_00_idp_all gives nothing extra here (only in sync).
	// Only IDPs that are running today and not canceled.
	// ---------------------------------------------------------------------------------------------

	/**
	 * GET /idp — Development · IDP list: every visible IDP, with targets and their entries nested so one
	 * call covers the list and My Task. Entries use the idp_actual_by_target_id shape, newest first.
	 */
	public function idp(Request $request)
	{
		$user_nik = (string)$this->getNik($request->bearerToken());

		$data = $this->with_entries($this->visible_idp_builder($user_nik))->map(function ($idp) {
			$header = $this->idp_header($idp);

			return [
				"id" => $header["id"],
				"tipe_idp" => $header["tipe_idp"],
				"keterangan_idp" => $this->null_if_empty($header["keterangan_idp"]),
				"tgl_mulai" => $this->null_if_empty($header["tgl_mulai"]),
				"tgl_selesai" => $this->null_if_empty($header["tgl_selesai"]),
				"nik_staff" => $header["nik_staff"],
				"nama_staff" => $header["nama_staff"],
				"jabatan_staff" => $this->null_if_empty($header["jabatan_staff"]),
				"nik_leader" => $header["nik_leader"],
				"nama_leader" => $header["nama_leader"],
				"idp_targets" => $idp->idpTargets->map(fn($target) => $this->idp_target_item($idp, $target))->values(),
			];
		})->values();

		return $this->jsonTrue(["data" => $data, "message" => __('domain.get_idp_successfully_8ea4ee')]);
	}

	/**
	 * GET /idp_target_by_nik?nik= — targets of the running IDPs where [nik] (default: the user) is mentee,
	 * mentor or PIC, each with its idp_id. [nik] must be the user, a subordinate in their branch, or anyone
	 * for super admin (roles_00_employee); otherwise 403.
	 */
	public function idp_target_nik(Request $request)
	{
		$user_nik = (string)$this->getNik($request->bearerToken());
		$nik = (string)($request->query('nik') ?: $user_nik);
		if (!$this->can_see_employee($user_nik, $nik)) return $this->jsonFalse(__('domain.employee_is_not_your_team_member_0c61c9'), 403);

		$data = $this->with_entries($this->idp_builder($nik, null))->flatMap(fn($idp) => $idp->idpTargets->map(
			fn($target) => ["idp_id" => (string)$idp->id] + $this->idp_target_item($idp, $target)
		))->values();

		return $this->jsonTrue(["data" => $data, "message" => __('domain.get_idp_target_successfully_6c443d')]);
	}

	/**
	 * Running IDPs the user may open online: mentee (staff), mentor (leader) or PIC of a target, or the
	 * mentee is a subordinate in the user's branch (view only; saving follows the target's allow_* flags).
	 */
	private function visible_idp_builder(string $user_nik)
	{
		$subordinates = $this->subordinate_niks($user_nik);

		// idp_builder with roles_00 = every running IDP; the visibility rule is added here instead
		return $this->idp_builder($user_nik, true)->where(function ($query) use ($user_nik, $subordinates) {
			$query->where('nik_leader', $user_nik)
				->orWhere('nik_staff', $user_nik)
				->orWhereHas('idpTargets', fn($query) => $query->where('nik_pic', $user_nik))
				->orWhereIn('nik_staff', $subordinates);
		});
	}

	/** The IDP is one the user may open online (GET above); also the rule for reviewing its entries. */
	public function can_view_idp(string $user_nik, ?string $idp_id): bool
	{
		return $idp_id !== null && $this->visible_idp_builder($user_nik)->whereKey($idp_id)->exists();
	}

	/** Runs the builder with everything idp_target_item needs. */
	private function with_entries($builder)
	{
		return $builder->orderBy('tgl_mulai')->get()->loadMissing([
			'idpTargets.idpActuals.idpActualFiles',
			'idpTargets.idpActuals.created_nik',
			'idpTargets.idpActuals.idpActualReviews.created_nik',
		]);
	}

	/** One target as GET /idp and GET /idp_target_by_nik send it; entries newest first. */
	private function idp_target_item($idp, $target): array
	{
		return [
			"id" => (string)$target->id,
			"target" => (string)$target->target,
			"nama_kompetensi" => $target->kompetensi?->nama,
			"periode" => (string)$target->periode,
			"quantity" => $this->null_if_empty($target->quantity),
			"uom" => $this->null_if_empty($target->uom),
			"due_date" => $this->null_if_empty($target->due_date),
			"allow_mentee" => $target->allow_mentee == 1,
			"allow_mentor" => $target->allow_mentor == 1,
			"allow_pic" => $target->allow_pic == 1,
			"nik_pic" => $this->null_if_empty($target->pic_job->nik ?? $target->nik_pic),
			"nama_pic" => $this->null_if_empty($target->pic_job->nama ?? null),
			"idp_actuals" => $this->newest_first($target->idpActuals)->map(fn($actual) => $this->idp_actual_row($actual, $idp, $target)),
		];
	}

	/**
	 * GET /idp_actual_new?page=&limit= — entries of every visible IDP, newest first
	 * (informance idp_actual_new). `next_page_url` is null on the last page.
	 */
	public function idp_actual_new(Request $request)
	{
		$user_nik = (string)$this->getNik($request->bearerToken());
		$page = max(1, (int)$request->query('page', 1));
		$limit = min(500, max(1, (int)$request->query('limit', 10)));

		$idps = $this->with_entries($this->visible_idp_builder($user_nik));

		// [actual, idp, target] so only the requested page is built into rows.
		$entries = $idps->flatMap(fn($idp) => $idp->idpTargets->flatMap(
			fn($target) => $target->idpActuals->map(fn($actual) => [$actual, $idp, $target])
		))->sortByDesc(fn($entry) => $this->entry_sort_key($entry[0]))->values();

		$paginate = new LengthAwarePaginator($entries->forPage($page, $limit)->values(), $entries->count(), $limit, $page, [
			'path' => $request->url(),
			'query' => $request->query(),
		]);

		return $this->jsonTrue([
			"data" => $paginate->getCollection()->map(fn($entry) => $this->idp_actual_row(...$entry))->toArray(),
			"next_page_url" => $paginate->nextPageUrl(),
			"total_data" => $entries->count(),
			"message" => __('domain.get_idp_actual_successfully_b118c9'),
		]);
	}

	/**
	 * GET /idp_actual_by_target_id?id= — entries of one target, newest first. 403 when its IDP is not visible.
	 */
	public function idp_actual_by_target_id(Request $request)
	{
		$id = (string)$request->query('id', '');
		if ($id === '') return $this->jsonFalse(__('domain.the_id_field_is_required_87ad5e'));

		$user_nik = (string)$this->getNik($request->bearerToken());
		$idp = $this->visible_idp_builder($user_nik)->whereHas('idpTargets', fn($q) => $q->where('id', $id))->first();
		if (!$idp) {
			if (!TrnIDPTargetModel::whereKey($id)->exists()) return $this->jsonFalse(__('domain.idp_target_value_not_found_eb4110', ['arg1' => ($id)]), 404);
			return $this->jsonFalse(__('domain.you_can_t_see_idp_target_value_14c56c', ['arg1' => ($id)]), 403);
		}

		$idp->loadMissing([
			'idpTargets.idpActuals.idpActualFiles',
			'idpTargets.idpActuals.created_nik',
			'idpTargets.idpActuals.idpActualReviews.created_nik',
		]);
		$target = $idp->idpTargets->firstWhere('id', $id);
		$data = $this->newest_first($target->idpActuals)->map(fn($actual) => $this->idp_actual_row($actual, $idp, $target));

		return $this->jsonTrue(["data" => $data, "message" => __('domain.get_idp_actual_successfully_b118c9')]);
	}

	/**
	 * GET /idp_actual_photo/{id}/{index} — photo number {index} (from 1) of an entry, the target of its
	 * photo_urls. 403 when its IDP is not visible (same rule as idp_actual_by_target_id).
	 */
	public function idp_actual_photo(Request $request, string $id, int $index)
	{
		$actual = TrnIDPActualModel::with(['idpTarget', 'idpActualFiles'])->find($id);
		if (!$actual || !$actual->idpTarget) return $this->jsonFalse(__('domain.idp_actual_value_not_found_a01056', ['arg1' => ($id)]), 404);

		$user_nik = (string)$this->getNik($request->bearerToken());
		if (!$this->can_view_idp($user_nik, $actual->idpTarget->idp_id)) return $this->jsonFalse(__('domain.you_can_t_see_idp_actual_value_0139a3', ['arg1' => ($id)]), 403);

		$file = $this->photo_files($actual)->get($index - 1);
		if (!$file || !file_exists($file->file_path)) return $this->jsonFalse(__('domain.photo_value_of_idp_actual_value_not_found_bf9200', ['arg1' => ($index), 'arg2' => ($id)]), 404);

		return response()->file($file->file_path);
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

	/** The entry's photos in a fixed order, so photo_urls[i] and idp_actual_photo/{id}/{i + 1} match. */
	private function photo_files($actual)
	{
		return $actual->idpActualFiles->sortBy(fn($file) => $file->getKey())->values();
	}

	private function idp_header($idp): array
	{
		return [
			"id" => (string)$idp->id,
			"nik_leader" => (string)($idp->leader_job->nik ?? $idp->nik_leader ?? ""),
			"jabatan_leader" => (string)($idp->leader_job->nama_jabatan ?? ""),
			"nama_leader" => (string)($idp->leader_job->nama ?? ""),
			"nik_staff" => (string)($idp->staff_job->nik ?? $idp->nik_staff ?? ""),
			"jabatan_staff" => (string)($idp->staff_job->nama_jabatan ?? ""),
			"nama_staff" => (string)($idp->staff_job->nama ?? ""),
			"tgl_mulai" => (string)$idp->tgl_mulai,
			"tgl_selesai" => (string)$idp->tgl_selesai,
			"tipe_idp" => (string)$idp->tipe_idp,
			"keterangan_idp" => (string)$idp->keterangan_idp,
		];
	}

	/**
	 * One entry as GET /idp, /idp_actual_new and /idp_actual_by_target_id send it. created_by decides
	 * "mine"; review is one of the quality texts, or null / "Empty" for a comment only.
	 */
	private function idp_actual_row($actual, $idp, $target): array
	{
		return [
			"id" => (string)$actual->id,
			"idp_id" => (string)$idp->id,
			"idp_target_id" => (string)$target->id,
			"actual_date" => (string)$actual->actual_date,
			"keterangan_actual" => (string)$actual->keterangan_actual,
			"created_by" => (string)$actual->created_by,
			"creator_name" => (string)($actual->created_nik->nama ?? ""),
			"photo_urls" => $this->photo_files($actual)->keys()
				->map(fn($i) => route('idp_actual_photo', ['id' => $actual->id, 'index' => $i + 1]))->values(),
			"idp_actual_reviews" => $actual->idpActualReviews->map(fn($review) => $this->actual_review_row($review))->values(),
		];
	}

	/** One saved entry in the GET shape, for the answer of POST /idp_actual. */
	public function entry(TrnIDPActualModel $actual): array
	{
		$actual->load([
			'idpTarget.idp',
			'idpActualFiles',
			'created_nik',
			'idpActualReviews' => fn($query) => $query->with('created_nik')->orderBy('created_at', 'DESC'),
		]);

		return $this->idp_actual_row($actual, $actual->idpTarget->idp, $actual->idpTarget);
	}

	private function idp_builder($user_nik, $roles_00)
	{
		if ($roles_00) {
			$builder = TrnIDPModel::withJobAtRegistration()->with([
				'leader',
				'staff',
				'idpTargets' => function ($query) {
					$query->withJobAtRegistration();
					$query->with('kompetensi');
					$query->with('pic');
					$query->with('developmentType');
					$query->with(['idpActuals' => function ($query) {
						$query->with([
							'idpActualReviews' => function ($query) {
								$query->with('created_nik')->orderBy('created_at', 'DESC');
							}
						]);
					}]);
				},
			])
				->where('tgl_mulai', '<=', date('Y-m-d'))
				->where('tgl_selesai', '>=', date('Y-m-d'));
		} else {
			$builder = TrnIDPModel::withJobAtRegistration()->with([
				'leader',
				'staff',
				'idpTargets' => function ($query) {
					$query->withJobAtRegistration();
					$query->with('kompetensi');
					$query->with('pic');
					$query->with('developmentType');
					$query->with(['idpActuals' => function ($query) {
						$query->with([
							'idpActualReviews' => function ($query) {
								$query->orderBy('created_at', 'DESC');
							},
							'created_nik'
						]);
					}]);
				},
			])
				->where('tgl_mulai', '<=', date('Y-m-d'))
				->where('tgl_selesai', '>=', date('Y-m-d'))
				->where(function ($query) use ($user_nik) {
					$query->where('nik_leader', $user_nik)
						->orWhere('nik_staff', $user_nik)
						->orWhereHas('idpTargets', function ($query) use ($user_nik) {
							$query->where('nik_pic', $user_nik);
						});
				});
		}

		$builder = $builder->whereNull('canceled_at');

		return $builder;
	}

	public function storageData($ids, $count = true)
	{
		if ($count) {
			$data = 0;
		} else {
			$data = [];
		}

		if (count($ids) > 0) {
			foreach ($ids as $id) {

				$idp_file = TrnIDPActualFileModel::where('idp_actual_id', $id)->get();

				if ($idp_file) {
					if ($count) {
						foreach ($idp_file as $file) {
							if (file_exists($file->file_path)) {
								$data += 1;
							}
						}
					} else {
						$image = [];

						foreach ($idp_file as $file) {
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
