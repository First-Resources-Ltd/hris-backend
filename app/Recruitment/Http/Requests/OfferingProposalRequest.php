<?php

namespace App\Recruitment\Http\Requests;

use Illuminate\Validation\Rule;

/**
 * POST /offerings/{id}/proposals and PATCH /offering-proposals/{p}: the letter fields of a draft version. Everything
 * is optional here; submitting checks that the letter is complete. allowances, when sent, replaces the whole list.
 */
class OfferingProposalRequest extends ApiRequest
{
	protected string $label = 'Offering proposal';

	public function rules(): array
	{
		$hrMaster = 'hr_master_2026.';
		$money = ['sometimes', 'nullable', 'numeric', 'min:0', 'max:9999999999999'];

		return [
			'kode_perusahaan' => ['sometimes', 'nullable', 'string', Rule::exists($hrMaster . 'mst_perusahaan', 'kode')->where('aktif', 1)],
			'kode_posisi' => ['sometimes', 'nullable', 'string', Rule::exists($hrMaster . 'mst_posisi', 'kode')],
			'kode_tingkat_jabatan' => ['sometimes', 'nullable', 'string', Rule::exists($hrMaster . 'mst_tingkat_jabatan', 'kode')->where('aktif', 1)],
			'kode_tipe_karyawan' => ['sometimes', 'nullable', 'string', Rule::exists($hrMaster . 'mst_tipe_karyawan', 'kode')->where('aktif', 1)],
			'durasi_kontrak_bulan' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:120'],
			'kode_lokasi' => ['sometimes', 'nullable', 'string', Rule::exists($hrMaster . 'mst_lokasi', 'kode')->where('aktif', 1)],
			'nik_atasan' => ['sometimes', 'nullable', 'string', Rule::exists($hrMaster . 'mst_biodata', 'nik')],
			'tanggal_bergabung' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
			'gaji_pokok' => $money,
			'tunjangan_prestasi' => $money,
			'tunjangan_transport' => $money,
			'medical_rawat_jalan' => $money,
			'medical_rawat_inap' => $money,
			'catatan' => ['sometimes', 'nullable', 'string'],
			'allowances' => ['sometimes', 'array'],
			'allowances.*.jenis' => ['required', Rule::in(['negosiasi', 'mapping'])],
			'allowances.*.nama' => ['required', 'string', 'max:100'],
			'allowances.*.jumlah' => ['required', 'numeric', 'min:0', 'max:9999999999999'],
		];
	}
}
