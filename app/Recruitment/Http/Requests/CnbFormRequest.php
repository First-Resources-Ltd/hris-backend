<?php

namespace App\Recruitment\Http\Requests;

use Illuminate\Validation\Rule;

/**
 * PUT /portal/cnb: save the C&B form (nothing is required to save; submit checks completeness). items, when sent, replaces all
 * lines. A line names its template line with kode_field (kode_komponen is the old name, still accepted). The checks against the
 * candidate's template (known line, its columns, repeats, the name of a repeatable line) are in PortalCnbController::lines().
 */
class CnbFormRequest extends ApiRequest
{
	protected string $label = 'C&B form';

	public function rules(): array
	{
		$money = ['nullable', 'numeric', 'min:0', 'max:9999999999999'];

		return [
			'kode_tipe_ptkp' => ['sometimes', 'nullable', 'string', Rule::exists('hr_master_2026.mst_tipe_ptkp', 'kode')],
			'posisi_saat_ini' => ['sometimes', 'nullable', 'string', 'max:150'],
			'perusahaan_saat_ini' => ['sometimes', 'nullable', 'string', 'max:150'],
			'thp_saat_ini' => ['sometimes', ...$money],
			'thp_diharapkan' => ['sometimes', ...$money],
			'items' => ['sometimes', 'array'],
			'items.*.kode_field' => ['required_without:items.*.kode_komponen', 'nullable', 'string', 'max:50'],
			'items.*.kode_komponen' => ['nullable', 'string', 'max:50'],
			'items.*.nama_komponen' => ['nullable', 'string', 'max:150'],
			'items.*.sisi' => ['required', Rule::in(['current', 'expected'])],
			'items.*.urutan' => ['sometimes', 'integer', 'min:1', 'max:7'],
			'items.*.basis' => ['nullable', Rule::in(['nett', 'gross'])],
			// minus only on an Other line (checked in PortalCnbController::lines())
			'items.*.jumlah' => ['nullable', 'numeric', 'between:-9999999999999,9999999999999'],
			'items.*.ya_tidak' => ['nullable', 'boolean'],
			'items.*.hari' => ['nullable', 'integer', 'min:0', 'max:366'],
			'items.*.tenor_tahun' => ['nullable', 'integer', 'min:0', 'max:99'],
			'items.*.keterangan' => ['nullable', 'string', 'max:1000'],
			'items.*.nama' => ['nullable', 'string', 'max:150'],
		];
	}
}
