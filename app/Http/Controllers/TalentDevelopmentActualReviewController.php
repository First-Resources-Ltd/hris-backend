<?php

namespace App\Http\Controllers;

use App\Http\Requests\TalentDevelopmentActualReviewRequest;
use App\Http\Resources\TrnTalentDevelopmentActualReviewResource;
use App\Models\TrnTalentDevelopmentActualModel;
use App\Models\TrnTalentDevelopmentActualReviewModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class TalentDevelopmentActualReviewController extends BaseController
{
	/** Loaded for TrnTalentDevelopmentActualReviewResource's creator_* / updater_* fields */
	public const REVIEWER_RELATIONS = [
		'created_nik.riwayat_posisi.trn_posisi.posisi',
		'updated_nik.riwayat_posisi.trn_posisi.posisi',
	];

	public function index(Request $request)
	{
		$nik = (string)$this->getNik($request->bearerToken());

		$data = $this->review_query($nik)->orderBy('created_at', 'DESC')->get();

		$res['data'] = $data->map(fn($value) => new TrnTalentDevelopmentActualReviewResource($value));
		$res['message'] = __('domain.successfully_retrieved_talent_development_actual_review_data_70bc83');
		return $this->jsonTrue($res);
	}

	public function show(Request $request, string $id)
	{
		$nik = (string)$this->getNik($request->bearerToken());

		$data = $this->review_query($nik)->where('id', $id)->first();
		if (!$data) {
			$res["message"] = __('domain.talent_development_actual_review_not_found_868663');
			$this->jsonFalse($res);
		}

		$res['data'] = new TrnTalentDevelopmentActualReviewResource($data);
		$res['message'] = __('domain.successfully_retrieved_talent_development_actual_review_data_70bc83');
		return $this->jsonTrue($res);
	}

	public function store(TalentDevelopmentActualReviewRequest $request)
	{
		$input = $request->validated();
		$nik = (string)$this->getNik($request->bearerToken());

		$actual = TrnTalentDevelopmentActualModel::with('tdTargets.talentDevelopment')->find($input['talent_development_actual_id']);
		if (!(new TalentDevelopmentActualController())->can_access_td($nik, $actual?->tdTargets?->talentDevelopment)) {
			$res["message"] = __('domain.you_are_not_authorized_8cb51c');
			$this->jsonFalse($res, 403);
		}

		$dt_header = [
			'talent_development_actual_id' => $input['talent_development_actual_id'],
			'people_comment' => $input['people_comment'],
			'review' => $input['review'],
			'created_by' => $nik,
		];

		// Same as informance: re-sending an identical review returns the existing one
		$exists_review = TrnTalentDevelopmentActualReviewModel::where($dt_header)->first();
		if ($exists_review) {
			$res["data"] = (string)$exists_review->id;
			$res["message"] = __('domain.talent_development_actual_review_saved_successfully_ffe02e');
			return $this->jsonTrue($res);
		}

		try {
			$review = new TrnTalentDevelopmentActualReviewModel();
			foreach ($dt_header as $field => $value) {
				$review->$field = $value;
			}
			$review->last_ip_address = $request->ip();
			$review->updated_by = $nik;
			$review->save();
		} catch (\Throwable $th) {
			Log::error($th);
			$res["message"] = __('domain.failed_to_save_talent_development_actual_review_d24e62');
			$this->jsonFalse($res);
		}

		$res["data"] = (string)$review->id;
		$res["message"] = __('domain.talent_development_actual_review_saved_successfully_ffe02e');
		return $this->jsonTrue($res);
	}

	private function review_query(string $nik): Builder
	{
		$builder = TrnTalentDevelopmentActualReviewModel::with(self::REVIEWER_RELATIONS);

		$td_actual = new TalentDevelopmentActualController();
		if (!$td_actual->is_roles_00($nik)) {
			$builder->whereHas('tdActual.tdTargets.talentDevelopment', $td_actual->accessible_td($nik));
		}

		return $builder;
	}
}
