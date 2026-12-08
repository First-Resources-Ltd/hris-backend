<?php

namespace App\Recruitment\Http\Requests;

use App\Recruitment\Enums\AppliedCandidateStatus;
use App\Recruitment\Enums\CandidateStatus;
use App\Recruitment\Enums\EducationLevel;
use Illuminate\Validation\Rule;

/**
 * POST /candidates: HR picks a shortlisted applicant; only the applicant's kode is sent, the rest is copied (the steps from the
 * PTK's recruitment template).
 * PUT/PATCH /candidates/{kode}: edit the copied fields or move the status forward (release has its own endpoint).
 */
class CandidateRequest extends ApiRequest
{
	protected string $label = 'Candidate';

	public function rules(): array
	{
		if ($this->isCreate()) {
			return [
				'kode_applied_candidate' => [
					'required', 'string',
					Rule::exists('talent_recruitment.trn_applied_candidate', 'kode')
						->where('status', AppliedCandidateStatus::Shortlisted->value),
					Rule::unique('talent_recruitment.trn_candidate', 'kode_applied_candidate'),
				],
				// the steps come from the PTK's recruitment template
				'tahapan' => ['prohibited'],
				// only to recognise the person (an applicant HR enters by hand): see CandidateElsewhere; not saved here
				'no_identitas' => ['sometimes', 'nullable', 'string', 'max:30'],
			];
		}

		return [
			'nama_depan' => ['sometimes', 'string', 'max:100'],
			'nama_belakang' => ['nullable', 'string', 'max:100'],
			'no_hp' => ['sometimes', 'string', 'max:20'],
			'email' => ['sometimes', 'email', 'max:100'],
			'kode_domisili' => ['sometimes', 'string', Rule::exists('hr_master_2026.mst_provinsi', 'kode')],
			'is_fresh_graduate' => ['sometimes', 'boolean'],
			'tahun_pengalaman' => ['sometimes', 'numeric', 'min:0', 'max:999.9'],
			'kode_posisi' => ['nullable', 'string', Rule::exists('hr_master_2026.mst_posisi', 'kode')],
			// the rest of the profile form the candidate filled at POST /apply (UAT 2026-11-27): kept on the application row
			'tanggal_lahir' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'before:today'],
			'pendidikan_terakhir' => ['sometimes', 'nullable', Rule::enum(EducationLevel::class)],
			'posisi_pengalaman' => ['sometimes', 'nullable', 'string', 'max:100'],
			// the last position picked from the master (the application's kode_posisi; kode_posisi above is the candidate's own)
			'kode_posisi_terakhir' => ['sometimes', 'nullable', 'string', Rule::exists('hr_master_2026.mst_posisi', 'kode')],
			'perusahaan_terakhir' => ['sometimes', 'nullable', 'string', 'max:150'],
			'kode_sumber_kandidat' => ['sometimes', 'nullable', 'string', Rule::exists('talent_recruitment.mst_sumber_kandidat', 'kode')],
			// cv_url is read-only: it is copied from the applicant, who uploaded the CV through POST /apply
			'status' => ['sometimes', Rule::in([CandidateStatus::WaitingUserReview->value, CandidateStatus::ConfirmedByUser->value])],
			'active' => ['sometimes', 'boolean'],
		];
	}

	public function messages(): array
	{
		return [
			'kode_applied_candidate.exists' => 'The applicant does not exist or is not shortlisted.',
			'kode_applied_candidate.unique' => 'This applicant has already been picked.',
			'tahapan.prohibited' => "The steps come from the PTK's recruitment template and cannot be sent.",
			'status.in' => 'Status can only move to waiting_user_review or confirmed_by_user. Use the release endpoint to release a candidate.',
		];
	}
}
