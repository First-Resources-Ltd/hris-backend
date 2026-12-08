<?php

namespace App\Recruitment\Http\Requests;

use Illuminate\Validation\Rule;

/** Shared rules for the small kode / nama / aktif masters. kode is chosen on create and cannot change after. */
abstract class MasterDataRequest extends ApiRequest
{
	/** Table in the talent_recruitment database, e.g. mst_alasan. */
	abstract protected function table(): string;

	public function rules(): array
	{
		return [
			'kode' => $this->isCreate()
				? ['required', 'string', 'max:10', 'alpha_dash', Rule::unique('talent_recruitment.' . $this->table(), 'kode')]
				: ['prohibited'],
			'nama' => [$this->requiredOnCreate(), 'string', 'max:100'],
			'aktif' => ['sometimes', 'boolean'],
		];
	}
}
