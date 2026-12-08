<?php

namespace App\Recruitment\Http\Requests;

use App\Recruitment\Enums\AlasanKategori;
use Illuminate\Validation\Rule;

/**
 * {kode_alasan, catatan?} on an offering's bad paths: revise, reject, negotiate, decline, and rejecting a signed copy
 * (which also sends back signed_uploaded_at, the copy HR looked at). The reason must be an active offering reason.
 */
class OfferingReasonRequest extends ApiRequest
{
	protected string $label = 'Offering reason';

	public function rules(): array
	{
		$rejectingSigned = $this->route()?->getActionMethod() === 'rejectSigned';

		return [
			'kode_alasan' => ['required', 'string', Rule::exists('talent_recruitment.mst_alasan', 'kode')
				->where('aktif', 1)->where('kategori', AlasanKategori::Offering->value)],
			'catatan' => ['nullable', 'string'],
			'signed_uploaded_at' => [$rejectingSigned ? 'required' : 'prohibited', 'date_format:Y-m-d H:i:s'],
		];
	}

	public function messages(): array
	{
		return ['kode_alasan.exists' => 'The reason must be an active offering reason.'];
	}

	public function after(): array
	{
		return [$this->reasonNoteRule()];
	}
}
