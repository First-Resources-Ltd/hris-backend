<?php

namespace App\Recruitment\Http\Requests;

use App\Recruitment\Enums\AlasanKategori;
use Illuminate\Validation\Rule;

/** /alasan: kode / nama / aktif like the other masters, plus kategori (umum or offering, default umum) and wajib_catatan. */
class MstAlasanRequest extends MasterDataRequest
{
	protected string $label = 'Alasan';

	protected function table(): string
	{
		return 'mst_alasan';
	}

	public function rules(): array
	{
		return [
			...parent::rules(),
			'kategori' => ['sometimes', Rule::enum(AlasanKategori::class)],
			// "Lainnya": the user must write the reason in the notes wherever it is picked
			'wajib_catatan' => ['sometimes', 'boolean'],
		];
	}
}
