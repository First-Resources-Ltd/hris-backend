<?php

namespace App\Recruitment\Http\Requests;

use App\Recruitment\Enums\AlasanKategori;
use Illuminate\Validation\Rule;

/** POST /talent-requests/{kode}/cancel {kode_alasan, catatan?}: the reason must be an active general reason. */
class TalentRequestCancelRequest extends ApiRequest
{
	protected string $label = 'PTK cancellation';

	public function rules(): array
	{
		return [
			'kode_alasan' => ['required', 'string', Rule::exists('talent_recruitment.mst_alasan', 'kode')
				->where('aktif', 1)->where('kategori', AlasanKategori::Umum->value)],
			'catatan' => ['nullable', 'string'],
		];
	}

	public function messages(): array
	{
		return ['kode_alasan.exists' => 'The reason must be an active general reason.'];
	}

	public function after(): array
	{
		return [$this->reasonNoteRule()];
	}
}
