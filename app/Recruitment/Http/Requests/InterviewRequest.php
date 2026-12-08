<?php

namespace App\Recruitment\Http\Requests;

use App\Recruitment\Enums\InterviewStatus;
use App\Recruitment\Http\Requests\Concerns\ValidatesInterviewPlace;
use Illuminate\Validation\Rule;

/**
 * POST /interviews: schedule a session for a candidate. Exactly one of a location (offline) or a meeting link (online), the
 * invited users (employee NIKs, at least two) with pengisi_form, the one of them who fills the user form, and penyetuju, another
 * one who approves or rejects it (the user's call, 2026-11-02).
 * PUT/PATCH /interviews/{id}: edit the schedule (users optional, then pengisi_form and penyetuju too), or close it as done or no_show (an
 * interview cannot be cancelled) (rescheduling has its own endpoint because it creates a new session).
 */
class InterviewRequest extends ApiRequest
{
	use ValidatesInterviewPlace;

	protected string $label = 'Interview';

	public function rules(): array
	{
		$required = $this->requiredOnCreate();

		return [
			'kode_candidate' => $this->isCreate()
				? ['required', 'string', Rule::exists('talent_recruitment.trn_candidate', 'kode')]
				: ['prohibited'],
			'kode_talent_request' => ['nullable', 'string', 'max:13'],
			'waktu_mulai' => [$required, 'date_format:Y-m-d H:i:s'],
			'waktu_selesai' => ['nullable', 'date_format:Y-m-d H:i:s', 'after:waktu_mulai'],
			'lokasi' => ['nullable', 'string', 'max:255'],
			'link' => ['nullable', 'url', 'max:255'],
			'users' => [$this->isCreate() ? 'required' : 'sometimes', 'array', 'min:1', 'max:20'],
			'users.*' => ['required', 'string', 'max:10', 'distinct', Rule::exists('hr_master_2026.mst_biodata', 'nik')],
			// who fills and who approves the user report: optional here, set later with PUT /interviews/{id}/form-roles (UAT 2026-11-30)
			'pengisi_form' => ['sometimes', 'nullable', 'string', 'in:' . implode(',', (array) $this->input('users', []))],
			'penyetuju' => ['sometimes', 'nullable', 'string', 'in:' . implode(',', (array) $this->input('users', [])), 'different:pengisi_form'],
			// a note from the recruiter to the candidate, under the schedule in the invitation email (UAT 2026-11-30)
			'catatan_kandidat' => ['sometimes', 'nullable', 'string', 'max:2000'],
			'status' => $this->isCreate()
				? ['prohibited']
				// an interview is not cancelled (the user's call, 2026-10-28): move it with reschedule instead
				: ['sometimes', Rule::in([InterviewStatus::Done->value, InterviewStatus::NoShow->value])],
		];
	}

	public function after(): array
	{
		return [$this->interviewPlaceRule($this->isCreate() ? null : $this->route('interview'))];
	}

	public function messages(): array
	{
		return [
			'users.required' => 'Pick at least one user to invite.',
			'pengisi_form.in' => 'The user who fills the interview form must be one of the invited users.',
			'pengisi_form.required_with' => 'Pick the user who fills the interview form.',
			'penyetuju.required_with' => 'Pick the user who approves the user interview form.',
			'penyetuju.in' => 'The user who approves the interview form must be one of the invited users.',
			'penyetuju.different' => 'The user who approves the interview form cannot be the one who fills it.',
			'status.in' => 'Status can only be set to done or no_show. An interview cannot be cancelled: use the reschedule endpoint to move it.',
		];
	}
}
