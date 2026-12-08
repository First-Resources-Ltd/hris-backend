<?php

namespace App\Http\Controllers;

use App\Http\Requests\IdpActualReviewRequest;
use App\Http\Resources\TrnIDPActualReviewResource;
use App\Models\TrnIDPActualModel;
use App\Models\TrnIDPActualReviewModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class IDPActualReviewController extends BaseController
{
	/** Loaded for TrnIDPActualReviewResource's creator_* / updater_* fields */
	public const REVIEWER_RELATIONS = [
		'created_nik.riwayat_posisi.trn_posisi.posisi',
		'updated_nik.riwayat_posisi.trn_posisi.posisi',
	];

	public function index(Request $request)
	{
		$nik = (string)$this->getNik($request->bearerToken());

		$data = $this->review_query($nik)->orderBy('created_at', 'DESC')->get();

		$res['data'] = $data->map(fn($value) => new TrnIDPActualReviewResource($value));
		$res['message'] = __('domain.successfully_retrieved_idp_actual_review_data_973cc7');
		return $this->jsonTrue($res);
	}

	public function show(Request $request, string $id)
	{
		$nik = (string)$this->getNik($request->bearerToken());

		$data = $this->review_query($nik)->where('id', $id)->first();
		if (!$data) $this->jsonFalse(__('domain.idp_actual_review_value_not_found_a151fe', ['arg1' => ($id)]));

		$res['data'] = new TrnIDPActualReviewResource($data);
		$res['message'] = __('domain.successfully_retrieved_idp_actual_review_data_973cc7');
		return $this->jsonTrue($res);
	}

	public function store(IdpActualReviewRequest $request)
	{
		$input = $request->validated();
		$nik = (string)$this->getNik($request->bearerToken());

		$actual = TrnIDPActualModel::with('idpTarget.idp')->find($input['idp_actual_id']);
		if (!(new IDPActualController())->can_access_target($nik, $actual?->idpTarget)) {
			$this->jsonFalse(__('domain.you_can_t_review_other_idp_actual_df6789'), 403);
		}

		try {
			$dt_header = [
				'idp_actual_id' => $input['idp_actual_id'],
				'people_comment' => $input['people_comment'],
				'review' => $input['review'],
				'created_by' => $nik,
			];

			// Same as informance: re-sending an identical review returns the existing one
			$review = TrnIDPActualReviewModel::where($dt_header)->first();
			if ($review) {
				$review->fill(['last_ip_address' => $request->ip()])->save();
			} else {
				$review = TrnIDPActualReviewModel::create($dt_header + ['last_ip_address' => $request->ip()]);
			}
		} catch (\Throwable $th) {
			Log::error($th);
			$this->jsonFalse(__('domain.failed_to_save_idp_actual_review_value_9fb35a', ['arg1' => ($th->getMessage())]));
		}

		$res['data'] = (string)$review->id;
		$res['message'] = __('domain.idp_actual_review_saved_successfully_bdfacd');
		return $this->jsonTrue($res);
	}

	private function review_query(string $nik): Builder
	{
		$builder = TrnIDPActualReviewModel::with(self::REVIEWER_RELATIONS);

		$idp_actual = new IDPActualController();
		if (!$idp_actual->is_roles_00($nik)) {
			$builder->whereHas('idpActual.idpTarget', $idp_actual->accessible_target($nik));
		}

		return $builder;
	}
}
