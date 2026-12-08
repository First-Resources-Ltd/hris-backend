<?php

namespace App\Recruitment\Http\Requests;

/** /sumber-kandidat: the master's fields plus whether the public application form offers it (tampil_di_portal) and its order (urutan). */
class MstSumberKandidatRequest extends MasterDataRequest
{
	protected string $label = 'Candidate source';

	protected function table(): string
	{
		return 'mst_sumber_kandidat';
	}

	public function rules(): array
	{
		return [
			...parent::rules(),
			'tampil_di_portal' => ['sometimes', 'boolean'],
			'urutan' => ['sometimes', 'integer', 'min:0', 'max:65535'],
		];
	}
}
