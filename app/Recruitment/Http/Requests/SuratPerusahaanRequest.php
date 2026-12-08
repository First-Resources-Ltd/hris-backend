<?php

namespace App\Recruitment\Http\Requests;

/** PUT|PATCH /surat-perusahaan/{kode}: every field is optional, and null (or an empty text) clears it. */
class SuratPerusahaanRequest extends ApiRequest
{
	protected string $label = 'Company letter details';

	public function rules(): array
	{
		return [
			'alamat' => ['sometimes', 'nullable', 'string', 'max:2000'],
			'no_kontak' => ['sometimes', 'nullable', 'string', 'max:50'],
			'nama_recruitment_manager' => ['sometimes', 'nullable', 'string', 'max:100'],
			'kop' => ['sometimes', 'nullable', 'string', 'max:2000'],
		];
	}
}
