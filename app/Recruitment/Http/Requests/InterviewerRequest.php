<?php

namespace App\Recruitment\Http\Requests;

use App\Recruitment\Enums\InterviewerRole;
use App\Recruitment\Enums\InterviewRecommendation;
use Illuminate\Validation\Rule;

/** POST /interviews/{id}/interviewers and PUT/PATCH /interviews/{id}/interviewers/{nik}. */
class InterviewerRequest extends ApiRequest
{
	protected string $label = 'Interviewer';

	public function rules(): array
	{
		$interviewId = $this->route('interview')?->id;

		return [
			'nik' => $this->isCreate()
				? [
					'required', 'string', 'max:10',
					Rule::exists('hr_master_2026.mst_biodata', 'nik'),
					Rule::unique('talent_recruitment.trn_interview_interviewer', 'nik')->where('kode_interview', $interviewId),
				]
				: ['prohibited'],
			// the recruiter joins as HR when the session is scheduled; only users are added here
			'peran' => $this->isCreate()
				? ['required', Rule::in([InterviewerRole::User->value])]
				: ['sometimes', Rule::enum(InterviewerRole::class)],
			'skor_max' => ['sometimes', 'integer', 'between:3,10'],
			'rekomendasi' => ['nullable', Rule::enum(InterviewRecommendation::class)],
			// required (min length from the interviewer's rules) when the recommendation differs from the rules
			'catatan_rekomendasi' => ['nullable', 'string', 'max:5000'],
			// the written report (brief "Interview Report" items 6 to 9), only once the interview is done
			'kesimpulan_penilaian' => ['nullable', 'string', 'max:5000'],
			'informasi_tambahan' => ['nullable', 'string', 'max:5000'],
			'remarks' => ['nullable', 'string', 'max:5000'],
			'catatan_tambahan' => ['nullable', 'string', 'max:5000'],
		];
	}

	public function messages(): array
	{
		return [
			'nik.unique' => 'This person is already an interviewer of this interview.',
			'peran.in' => 'Only users are added here: the recruiter joins as the HR interviewer when the interview is scheduled.',
		];
	}
}
