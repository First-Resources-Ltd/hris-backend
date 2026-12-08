<?php

namespace App\Recruitment\Http\Requests;

use App\Recruitment\Models\TrnInterviewInterviewerModel;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * POST /interviews/{id}/scores: an interviewer picks a criterion (skor may stay empty until filled).
 * PUT/PATCH /interviews/{id}/scores/{score}: fill or change skor and catatan.
 */
class InterviewScoreRequest extends ApiRequest
{
	protected string $label = 'Interview score';

	public function rules(): array
	{
		$interviewId = $this->route('interview')?->id;

		if ($this->isCreate()) {
			return [
				'nik' => [
					'required', 'string',
					Rule::exists('talent_recruitment.trn_interview_interviewer', 'nik')->where('kode_interview', $interviewId),
				],
				'kode_kriteria' => [
					'required', 'integer',
					Rule::exists('talent_recruitment.mst_interview_kriteria', 'id')->where('aktif', 1),
					Rule::unique('talent_recruitment.trn_interview_score', 'kode_kriteria')
						->where('kode_interview', $interviewId)
						->where('nik', $this->input('nik')),
				],
				'skor' => ['nullable', 'integer', 'min:0'],
				'catatan' => ['nullable', 'string', 'max:5000'],
			];
		}

		return [
			'skor' => ['nullable', 'integer', 'min:0'],
			// a scored criterion needs its evaluation note, at least 30 characters (UAT 2026-11-30)
			'catatan' => ['nullable', 'required_with:skor', 'string', 'min:' . \App\Recruitment\Http\Controllers\PublicInterviewFormController::NOTE_MIN, 'max:5000'],
		];
	}

	/** skor stays within the interviewer's own scale (skor_min..skor_max, copied from the interview template). */
	public function after(): array
	{
		return [
			function (Validator $validator) {
				if ($validator->errors()->isNotEmpty() || $this->input('skor') === null) return;

				$nik = $this->isCreate() ? $this->input('nik') : $this->route('score')?->nik;
				$interviewer = TrnInterviewInterviewerModel::where('kode_interview', $this->route('interview')?->id)
					->where('nik', $nik)
					->first();

				if ($interviewer && (int) $this->input('skor') > $interviewer->skor_max) {
					$validator->errors()->add('skor', "The skor may not be greater than the interviewer's skor_max ({$interviewer->skor_max}).");
				}
				if ($interviewer && (int) $this->input('skor') < $interviewer->skor_min) {
					$validator->errors()->add('skor', "The skor may not be lower than the interviewer's skor_min ({$interviewer->skor_min}).");
				}
			},
		];
	}

	public function messages(): array
	{
		return [
			'nik.exists' => 'This person is not an interviewer of this interview.',
			'kode_kriteria.exists' => 'The criterion does not exist or is inactive.',
			'kode_kriteria.unique' => 'This interviewer has already picked this criterion.',
		];
	}
}
