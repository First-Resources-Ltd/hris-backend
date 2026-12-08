<?php

namespace App\Recruitment\Http\Requests;

use Illuminate\Validation\Rule;

/**
 * POST calculate, POST save and PUT of candidates/{c}/cnb-proposals: the whole state of a C&B proposal version. Both sides are sent
 * (CURRENT lines and PROPOSAL lines): the backend does not read the candidate's form here. Every field is optional on save (work can be
 * kept half done); the calculation says what is missing. The checks that need payroll's database are in CnbProposalController::checkBody.
 * kode_perusahaan and kode_lokasi_payroll are the candidate's (saved on trn_candidate by a save, used as sent by calculate);
 * kode_tingkat_jabatan is the version's.
 */
class CnbProposalRequest extends ApiRequest
{
	protected string $label = 'C&B proposal';

	public function rules(): array
	{
		return [
			'tanggal_berlaku' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
			'kode_template_gaji' => ['sometimes', 'nullable', 'string', 'max:10'],
			'kode_bpjs_tk' => ['sometimes', 'nullable', 'string', 'max:20'],
			'kode_bpjs_kes' => ['sometimes', 'nullable', 'string', 'max:5'],
			'kode_tipe_ptkp' => ['sometimes', 'nullable', 'string', 'max:5', 'exists:hr_master_2026.mst_tipe_ptkp,kode'],
			'kode_perusahaan' => ['sometimes', 'nullable', 'string', 'max:5', Rule::exists('hr_master_2026.mst_perusahaan', 'kode')->where('aktif', 1)],
			'kode_lokasi_payroll' => ['sometimes', 'nullable', 'string', 'max:30'],
			'kode_tingkat_jabatan' => ['sometimes', 'nullable', 'string', 'max:10', Rule::exists('hr_master_2026.mst_tingkat_jabatan', 'kode')->where('aktif', 1)],
			// the CURRENT deductions worked out by the formulas instead of the candidate's (CnbProposalCalculator::CURRENT_RUMUS)
			'current_rumus' => ['sometimes', 'array'],
			'current_rumus.*' => ['string', 'distinct', 'in:' . implode(',', \App\Recruitment\Support\CnbProposalCalculator::CURRENT_RUMUS)],
			'lines' => ['sometimes', 'array'],
			'lines.*.kode_komponen_gaji' => ['required', 'string', 'max:5'],
			'lines.*.sisi' => ['required', 'in:current,proposal'],
			'lines.*.jumlah' => ['required', 'numeric', 'between:-9999999999999,9999999999999'],
			'lines.*.basis' => ['required', 'in:gross,nett'],
			'lines.*.periode' => ['required', 'in:bulanan,tahunan'],
			'lines.*.peran' => ['nullable', 'in:thr,bpc'],
			'benefits' => ['sometimes', 'array'],
			// a benefit row: a template benefit line (kode_field, urutan) or a free row (nama), with the answer per side
			'benefits.*.kode_field' => ['nullable', 'string', 'max:50'],
			'benefits.*.urutan' => ['nullable', 'integer', 'between:1,7'],
			'benefits.*.nama' => ['required', 'string', 'max:150'],
			'benefits.*.cnb_isian' => ['nullable', 'in:amount,ya_tidak,hari,teks,ya_tidak_teks,ya_tidak_amount_tenor'],
			'benefits.*.nilai_current' => ['nullable', 'array'],
			'benefits.*.nilai_expected' => ['nullable', 'array'],
			'benefits.*.nilai_proposal' => ['nullable', 'array'],
			'benefits.*.nilai_*.jumlah' => ['nullable', 'numeric', 'between:-9999999999999,9999999999999'],
			'benefits.*.nilai_*.ya_tidak' => ['nullable', 'boolean'],
			'benefits.*.nilai_*.hari' => ['nullable', 'integer', 'between:0,366'],
			'benefits.*.nilai_*.tenor_tahun' => ['nullable', 'integer', 'between:0,50'],
			'benefits.*.nilai_*.keterangan' => ['nullable', 'string', 'max:5000'],
			'benefits.*.keterangan' => ['nullable', 'string', 'max:5000'],
		];
	}
}
