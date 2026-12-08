<?php

namespace App\Recruitment\Http\Requests;

use App\Recruitment\Http\Requests\Concerns\ValidatesInterviewPlace;

/**
 * POST /interviews/{id}/reschedule: the new session. Location and link default to the old session's;
 * the result must have exactly one of them.
 */
class RescheduleInterviewRequest extends ApiRequest
{
	use ValidatesInterviewPlace;

	protected string $label = 'Reschedule interview';

	public function after(): array
	{
		return [$this->interviewPlaceRule($this->route('interview'))];
	}

	public function rules(): array
	{
		return [
			'waktu_mulai' => ['required', 'date_format:Y-m-d H:i:s'],
			'waktu_selesai' => ['nullable', 'date_format:Y-m-d H:i:s', 'after:waktu_mulai'],
			'lokasi' => ['nullable', 'string', 'max:255'],
			'link' => ['nullable', 'url', 'max:255'],
			// left out: the old session's note to the candidate carries over
			'catatan_kandidat' => ['sometimes', 'nullable', 'string', 'max:2000'],
		];
	}
}
