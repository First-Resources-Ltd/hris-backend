<?php

namespace App\Recruitment\Http\Requests;

use App\Recruitment\Models\TrnTalentPoolModel;
use Illuminate\Validation\Rule;

/**
 * POST /applied-candidates/{kode}/to-pool. The same fields as POST /talent-pools, except the ones that come from the
 * applicant (nama, email, no_hp, talent_request_id).
 */
class ToPoolRequest extends ApiRequest
{
	protected string $label = 'Save to talent pool';

	public function rules(): array
	{
		return [
			// left out, they are read from the applicant's PTK (position and department of its structure slot)
			'nama_jabatan_ptk' => ['nullable', 'string', 'max:100'],
			'nama_organisasi_ptk' => ['nullable', 'string', 'max:100'],
			// the same person is recognised by KTP number + birth date as well as by email; both or neither
			'no_identitas' => ['nullable', 'string', 'max:30'],
			'tanggal_lahir' => ['nullable', 'date_format:Y-m-d', 'before:today'],
			// why the person goes to the pool: a `pool` reason (UAT 2026-11-30)
			'kode_alasan' => ['required', 'string', Rule::exists('talent_recruitment.mst_alasan', 'kode')->where('aktif', 1)->where('kategori', 'pool')],
			'catatan' => ['nullable', 'string', 'max:1000'],
			'active' => ['sometimes', 'boolean'],
		];
	}

	/** The KTP number is cleaned (letters and digits only, upper case) so the blacklist lookup matches however it was typed. */
	protected function prepareForValidation(): void
	{
		if ($this->has('no_identitas') && (is_string($this->no_identitas) || $this->no_identitas === null)) {
			$this->merge(['no_identitas' => TrnTalentPoolModel::normaliseIdentity($this->no_identitas)]);
		}
	}

	public function withValidator($validator): void
	{
		$validator->after($this->reasonNoteRule());
		$validator->after(function ($validator) {
			$noIdentitas = $this->input('no_identitas');
			$tanggalLahir = $this->input('tanggal_lahir');

			if (($noIdentitas === null || $noIdentitas === '') !== ($tanggalLahir === null || $tanggalLahir === '')) {
				$validator->errors()->add('no_identitas', 'Send the KTP number and the birth date together.');
			}
		});
	}
}
