<?php

namespace App\Recruitment\Http\Requests;

use Illuminate\Validation\Rule;

/** POST /candidates/{kode}/release: the candidate is not open to the opportunity. */
class ReleaseCandidateRequest extends ApiRequest
{
	protected string $label = 'Release candidate';

	public function rules(): array
	{
		return [
			'kode_alasan' => ['required', 'string', Rule::exists('talent_recruitment.mst_alasan', 'kode')->where('aktif', 1)],
			'catatan' => ['nullable', 'string', 'max:1000'],
			'blacklist' => ['required', 'boolean'],
			'nama_jabatan_ptk' => ['required', 'string', 'max:100'],
			'nama_organisasi_ptk' => ['required', 'string', 'max:100'],
		];
	}

	public function after(): array
	{
		return [$this->reasonNoteRule()];
	}
}
