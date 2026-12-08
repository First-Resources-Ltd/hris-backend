<?php

namespace App\Recruitment\Http\Requests;

/**
 * PUT candidates/{c}/cnb-proposals/koreksi: one correction of a line of the candidate's C&B form. The line (kode_field) and the
 * target component are checked against the candidate's form and payroll in CnbProposalController::saveKoreksi.
 */
class CnbProposalKoreksiRequest extends ApiRequest
{
	protected string $label = 'C&B correction';

	public function rules(): array
	{
		return [
			'kode_field' => ['required', 'string', 'max:50'],
			'urutan' => ['sometimes', 'integer', 'between:1,7'],
			// rumus: kode_field pajak / jamsostek / bpjs_kes, the CURRENT deduction worked out by the formulas (CnbProposalCalculator)
			'aksi' => ['required', 'in:pindah,ubah,abaikan,nol,rumus'],
			'sisi' => ['required_if:aksi,ubah', 'nullable', 'in:current,expected'],
			'kode_komponen_gaji' => ['required_if:aksi,pindah', 'nullable', 'string', 'max:5'],
			'mode' => ['required_if:aksi,pindah', 'nullable', 'in:jumlahkan,ganti'],
			'jumlah' => ['nullable', 'numeric', 'between:-9999999999999,9999999999999'],
			'basis' => ['nullable', 'in:gross,nett'],
			'alasan' => ['nullable', 'string', 'max:2000'],
		];
	}
}
