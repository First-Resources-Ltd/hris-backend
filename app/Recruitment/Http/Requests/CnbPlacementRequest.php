<?php

namespace App\Recruitment\Http\Requests;

use Illuminate\Validation\Rule;

/** PUT candidates/{c}/cnb-proposals/penempatan: everything a C&B proposal is made for, picked by payroll on the offering page. */
class CnbPlacementRequest extends ApiRequest
{
	protected string $label = 'C&B placement';

	public function rules(): array
	{
		return [
			'kode_perusahaan' => ['required', 'string', 'max:5', Rule::exists('hr_master_2026.mst_perusahaan', 'kode')->where('aktif', 1)],
			'kode_lokasi_payroll' => ['required', 'string', 'max:30'],
			'kode_tingkat_jabatan' => ['required', 'string', 'max:10', Rule::exists('hr_master_2026.mst_tingkat_jabatan', 'kode')->where('aktif', 1)],
			'kode_template_gaji' => ['required', 'string', 'max:10'],
			'tanggal_bergabung' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
			'kode_tipe_ptkp' => ['required', 'string', 'max:5', 'exists:hr_master_2026.mst_tipe_ptkp,kode'],
		];
	}
}
