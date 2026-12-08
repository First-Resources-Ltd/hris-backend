<?php

namespace App\Recruitment\Http\Requests;

use Illuminate\Validation\Rule;

/**
 * POST candidates/{c}/cnb-proposals/generate: the header the sheet is laid out for and the Proposal payroll already typed (kept for
 * the components still in the template). Nothing is saved.
 */
class CnbProposalGenerateRequest extends ApiRequest
{
	protected string $label = 'C&B proposal generate';

	public function rules(): array
	{
		return [
			// the header is the candidate's (picked on the offering page); a value sent here is replaced by it
			'tanggal_berlaku' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
			'kode_template_gaji' => ['sometimes', 'nullable', 'string', 'max:10'],
			'kode_perusahaan' => ['sometimes', 'nullable', 'string', 'max:5', Rule::exists('hr_master_2026.mst_perusahaan', 'kode')->where('aktif', 1)],
			'kode_lokasi_payroll' => ['sometimes', 'nullable', 'string', 'max:30'],
			'kode_tingkat_jabatan' => ['sometimes', 'nullable', 'string', 'max:10', Rule::exists('hr_master_2026.mst_tingkat_jabatan', 'kode')->where('aktif', 1)],
			'proposal' => ['sometimes', 'array'],
			'proposal.*.kode_komponen_gaji' => ['required', 'string', 'max:5', 'distinct'],
			'proposal.*.jumlah' => ['required', 'numeric', 'between:-9999999999999,9999999999999'],
		];
	}
}
