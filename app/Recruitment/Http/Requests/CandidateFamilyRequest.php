<?php

namespace App\Recruitment\Http\Requests;

use App\Recruitment\Enums\Gender;
use App\Recruitment\Models\TrnCandidateFamilyModel;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\Rule;

/** /candidates/{kode}/families */
class CandidateFamilyRequest extends ApiRequest
{
	protected string $label = 'Candidate family';

	public function rules(): array
	{
		$required = $this->requiredOnCreate();

		return [
			'nama' => [$required, 'string', 'max:100'],
			'kode_hubungan' => [$required, 'string', Rule::exists('talent_recruitment.mst_hubungan', 'kode')->where('aktif', 1)],
			// set by the model for ayah/suami/ibu/istri; required for the other relations (see withValidator)
			'jenis_kelamin' => ['nullable', Rule::enum(Gender::class)],
			// HRIS requires it for the relations it takes; set by the model for suami/istri (see withValidator)
			'kode_status_pernikahan' => ['nullable', 'string', Rule::exists('hr_master_2026.mst_status_pernikahan', 'kode')->where('aktif', 1)],
			'tanggal_lahir' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
			'masih_hidup' => ['sometimes', 'boolean'],
			'pekerjaan' => ['nullable', 'string', 'max:100'],
		];
	}

	/**
	 * The row as it will be after this request (stored values + the sent ones) needs a gender unless its relation gives one, and a
	 * marital status when HRIS takes the relation and it does not give one.
	 */
	public function withValidator(Validator $validator): void
	{
		$validator->after(function (Validator $validator) {
			if ($validator->errors()->any()) return;
			$stored = $this->isCreate() ? null : TrnCandidateFamilyModel::where('kode_candidate', $this->routeCandidate()?->kode)->find($this->route('id'));
			$relation = $this->has('kode_hubungan') ? $this->input('kode_hubungan') : $stored?->kode_hubungan;
			$gender = $this->has('jenis_kelamin') ? $this->input('jenis_kelamin') : $stored?->jenis_kelamin;
			if (!isset(TrnCandidateFamilyModel::GENDER_OF_RELATION[$relation]) && blank($gender)) {
				$validator->errors()->add('jenis_kelamin', 'The gender is required for this relation.');
			}
			$status = $this->has('kode_status_pernikahan') ? $this->input('kode_status_pernikahan') : $stored?->kode_status_pernikahan;
			if (isset(TrnCandidateFamilyModel::HRIS_RELATION[$relation]) && !isset(TrnCandidateFamilyModel::STATUS_OF_RELATION[$relation]) && blank($status)) {
				$validator->errors()->add('kode_status_pernikahan', 'The marital status is required for this relation.');
			}
		});
	}
}
