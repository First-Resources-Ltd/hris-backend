<?php

namespace App\Recruitment\Http\Requests;

use Illuminate\Validation\Rule;

/** /lab: the code is generated, so it is never sent. nama is unique among labs. */
class MstLabRequest extends ApiRequest
{
	protected string $label = 'Lab';

	public function rules(): array
	{
		$required = $this->requiredOnCreate();

		return [
			'nama' => [$required, 'string', 'max:100',
				Rule::unique('talent_recruitment.mst_lab', 'nama')->ignore($this->route('lab')?->kode, 'kode')],
			'alamat' => [$required, 'string'],
			'telp' => ['nullable', 'string', 'max:50'],
			'aktif' => ['sometimes', 'boolean'],
		];
	}
}
