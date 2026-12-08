<?php

namespace App\Recruitment\Http\Requests;

use Closure;
use Illuminate\Validation\Rule;

/**
 * POST /candidates/{kode}/onboarding, PATCH /onboardings/{id} and POST /onboardings/{id}/post: the join date, the terms, and what
 * payroll types for the HRIS draft (start date, last SPT income).
 * No NIK: HRIS gives it (the user's call, 2026-11-06), so nik_manual is refused.
 */
class OnboardingRequest extends ApiRequest
{
	protected string $label = 'Onboarding';

	public function rules(): array
	{
		$hrMaster = 'hr_master_2026.';

		return [
			'tanggal_bergabung' => ['sometimes', 'required', 'date_format:Y-m-d', function (string $attribute, mixed $value, Closure $fail): void {
				if (is_string($value) && $value < now(resolve('app_timezone'))->toDateString()) $fail('The join date cannot be before today.');
			}],
			// the terms of an onboarding without an offering (an onboarding that follows one refuses them with 409)
			'kode_tipe_karyawan' => ['sometimes', 'nullable', 'string', Rule::exists($hrMaster . 'mst_tipe_karyawan', 'kode')->where('aktif', 1)],
			'durasi_kontrak_bulan' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:120'],
			'kode_posisi' => ['sometimes', 'nullable', 'string', Rule::exists($hrMaster . 'mst_posisi', 'kode')],
			'kode_tingkat_jabatan' => ['sometimes', 'nullable', 'string', Rule::exists($hrMaster . 'mst_tingkat_jabatan', 'kode')->where('aktif', 1)],
			'kode_perusahaan' => ['sometimes', 'nullable', 'string', Rule::exists($hrMaster . 'mst_perusahaan', 'kode')->where('aktif', 1)],
			'kode_lokasi' => ['sometimes', 'nullable', 'string', Rule::exists($hrMaster . 'mst_lokasi', 'kode')->where('aktif', 1)],
			'nik_atasan' => ['sometimes', 'nullable', 'string', Rule::exists($hrMaster . 'mst_biodata', 'nik')],
			// probation of a Permanent employee without an offering (with one it comes from the offer letter): > 0 = PRB in HRIS
			'masa_percobaan_bulan' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:24'],
			// what payroll types for the HRIS draft; the start date is checked against the join date by the controller
			'tanggal_mulai' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
			'spt_process' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
			'spt13' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:9999999999999999'],
			'spt18' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:9999999999999999'],
			'nik_manual' => ['prohibited'],
		];
	}

	public function messages(): array
	{
		return ['nik_manual.prohibited' => 'The NIK is given by HRIS, not by the recruitment.'];
	}
}
