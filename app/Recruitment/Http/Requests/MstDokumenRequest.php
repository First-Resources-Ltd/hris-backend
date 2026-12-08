<?php

namespace App\Recruitment\Http\Requests;

use App\Recruitment\Enums\DocumentSyarat;
use Illuminate\Validation\Rule;

/** /dokumen: kode / nama / aktif like the other masters, plus the candidate's instructions and the pre-tick rule. */
class MstDokumenRequest extends MasterDataRequest
{
	protected string $label = 'Dokumen';

	protected function table(): string
	{
		return 'mst_dokumen';
	}

	public function rules(): array
	{
		return [
			...parent::rules(),
			'deskripsi' => ['nullable', 'string'],
			'syarat' => [$this->requiredOnCreate(), Rule::enum(DocumentSyarat::class)],
		];
	}
}
