<?php

namespace App\Recruitment\Http\Requests;

/**
 * POST /talent-requests/{kode}/vacancy posts the vacancy: only the description may be sent (empty = from the position master);
 * everything else comes from the PTK, and the last day is the posting day + recruitment.vacancy_days. PUT|PATCH edits a posted
 * one (last day and description). The kind of hire is not asked: it is on the PTK (ESS), chosen by the hiring manager.
 */
class JobVacancyRequest extends ApiRequest
{
	protected string $label = 'Job vacancy';

	public function rules(): array
	{
		if ($this->isCreate()) {
			return [
				'deskripsi' => ['nullable', 'string'],
			];
		}

		return [
			'tanggal_nonaktif' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:today'],
			'deskripsi' => ['sometimes', 'nullable', 'string'],
		];
	}
}
