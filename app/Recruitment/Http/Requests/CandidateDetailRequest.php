<?php

namespace App\Recruitment\Http\Requests;

use App\Recruitment\Enums\EducationLevel;
use App\Recruitment\Enums\Gender;
use App\Recruitment\Support\CandidateAddress;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\Rule;

/** PUT /candidates/{kode}/detail: create or update the psychotest-step details. Every field is optional. */
class CandidateDetailRequest extends ApiRequest
{
	protected string $label = 'Candidate detail';

	/** Master code => the text typed under "Others" when the value is not in the master. Filling one clears the other. */
	public const OTHERS = [
		'tempat_lahir' => 'tempat_lahir_lainnya',
		'kode_institusi_pendidikan' => 'institusi_pendidikan_lainnya',
		'kode_jurusan_pendidikan' => 'jurusan_pendidikan_lainnya',
	];

	/** The candidate's role in their business (F.2). */
	public const PERAN_USAHA = ['pemilik', 'pengelola', 'mitra', 'lainnya'];

	public function rules(): array
	{
		$hubungan = Rule::exists('talent_recruitment.mst_hubungan', 'kode')->where('aktif', 1);

		return [
			// A. General information
			'jenis_kelamin' => ['nullable', Rule::enum(Gender::class)],
			'kewarganegaraan' => ['nullable', 'string', Rule::exists('hr_master_2026.mst_negara', 'kode')],
			'tempat_lahir' => ['nullable', 'string', Rule::exists('hr_master_2026.mst_kota', 'kode')],
			'tempat_lahir_lainnya' => ['nullable', 'string', 'max:100'],
			'tanggal_lahir' => ['nullable', 'date_format:Y-m-d', 'before:today'],
			'kode_status_pernikahan' => ['nullable', 'string', Rule::exists('hr_master_2026.mst_status_pernikahan', 'kode')],
			'kode_agama' => ['nullable', 'string', Rule::exists('hr_master_2026.mst_agama', 'kode')],
			'alamat_saat_ini' => ['nullable', 'string', 'max:1000'],
			// for HRIS: is the KTP address the current one? If not, it is required (with what is stored, see withValidator)
			'alamat_ktp_sama' => ['sometimes', 'nullable', 'boolean'],
			'alamat_ktp' => ['nullable', 'string', 'max:1000'],
			...$this->addressRules('saat_ini'),
			...$this->addressRules('ktp'),
			'no_identitas' => ['nullable', 'string', 'max:30'],
			'media_sosial' => ['nullable', 'string', 'max:255'],
			'tinggi_badan' => ['nullable', 'numeric', 'min:0', 'max:300'],
			'berat_badan' => ['nullable', 'numeric', 'min:0', 'max:500'],

			// C. Last formal education
			'jenjang' => ['nullable', Rule::enum(EducationLevel::class)],
			'kode_institusi_pendidikan' => ['nullable', 'string', Rule::exists('hr_master_2026.mst_institusi_pendidikan', 'kode')],
			'institusi_pendidikan_lainnya' => ['nullable', 'string', 'max:150'],
			// mst_jurusan_pendidikan also holds certifications (C... codes); only majors (E... codes) are valid here
			'kode_jurusan_pendidikan' => ['nullable', 'string', 'starts_with:E', Rule::exists('hr_master_2026.mst_jurusan_pendidikan', 'kode')],
			'jurusan_pendidikan_lainnya' => ['nullable', 'string', 'max:150'],
			'tahun_mulai' => ['nullable', 'integer', 'between:1901,2155'],
			'tahun_selesai' => ['nullable', 'integer', 'between:1901,2155', 'gte:tahun_mulai'],
			'fakultas' => ['nullable', 'string', 'max:100'],
			'pendidikan_tertinggi' => ['sometimes', 'nullable', 'boolean'],
			'ipk' => ['nullable', 'numeric', 'min:0', 'max:4'],

			// E. Compensation & benefits
			'gaji_saat_ini' => ['nullable', 'numeric', 'min:0'],
			'gaji_diharapkan' => ['nullable', 'numeric', 'min:0'],

			// F. Others: the explanation is required when the answer is yes
			'pernah_melamar' => ['sometimes', 'boolean'],
			'keterangan_pernah_melamar' => ['nullable', 'string', 'max:255', Rule::requiredIf(fn() => $this->boolean('pernah_melamar'))],
			'punya_usaha_sampingan' => ['sometimes', 'boolean'],
			// the old one-line answer: kept for old rows, the form now asks the business in parts (required when yes)
			'keterangan_usaha_sampingan' => ['nullable', 'string', 'max:255'],
			'jenis_usaha' => ['nullable', 'string', 'max:150', Rule::requiredIf(fn() => $this->boolean('punya_usaha_sampingan'))],
			'lokasi_usaha' => ['nullable', 'string', 'max:255', Rule::requiredIf(fn() => $this->boolean('punya_usaha_sampingan'))],
			'skala_usaha' => ['nullable', 'string', 'max:100', Rule::requiredIf(fn() => $this->boolean('punya_usaha_sampingan'))],
			'peran_usaha' => ['nullable', Rule::in(self::PERAN_USAHA), Rule::requiredIf(fn() => $this->boolean('punya_usaha_sampingan'))],
			'peran_usaha_lainnya' => ['nullable', 'string', 'max:100',
				Rule::requiredIf(fn() => $this->boolean('punya_usaha_sampingan') && $this->input('peran_usaha') === 'lainnya')],
			'punya_kerabat_di_perusahaan' => ['sometimes', 'boolean'],
			'nama_kerabat' => ['nullable', 'string', 'max:100', Rule::requiredIf(fn() => $this->boolean('punya_kerabat_di_perusahaan'))],
			'kode_hubungan_kerabat' => ['nullable', 'string', $hubungan, Rule::requiredIf(fn() => $this->boolean('punya_kerabat_di_perusahaan'))],

			// Emergency contact (family)
			'darurat_nama' => ['nullable', 'string', 'max:100'],
			// HRIS takes only these relations for the emergency contact (UAT 2026-11-30: a "Rekan kerja" contact was left out of the draft)
			'darurat_kode_hubungan' => ['nullable', 'string', $hubungan, Rule::in(\App\Recruitment\Support\HrisTransfer::emergencyRelationCodes())],
			'darurat_no_hp' => ['nullable', 'string', 'max:20'],
			'darurat_alamat' => ['nullable', 'string', 'max:255'],
		];
	}

	/**
	 * A code and its "Others" text are one value: the text is trimmed (empty = null), and whichever of the pair is filled clears
	 * the other (the code wins when both are sent).
	 */
	protected function prepareForValidation(): void
	{
		$merge = [];
		foreach (self::OTHERS as $code => $text) {
			if ($this->has($text)) {
				$value = is_string($this->input($text)) ? trim($this->input($text)) : $this->input($text);
				$merge[$text] = $value === '' ? null : $value;
			}
			if (filled($this->input($code))) {
				$merge[$text] = null;
			} elseif (filled($merge[$text] ?? null)) {
				$merge[$code] = null;
			}
		}
		// an address part: trimmed, empty = null; then the kota / provinsi codes or typed names, by the negara (CandidateAddress)
		foreach (CandidateAddress::partFields() as $field) {
			if ($this->has($field) && is_string($this->input($field))) $merge[$field] = trim($this->input($field)) === '' ? null : trim($this->input($field));
		}
		if ($merge) $this->merge($merge);
		foreach (CandidateAddress::KINDS as $kind) {
			if (!$this->has("kode_negara_$kind")) continue;
			$normalized = CandidateAddress::normalize($this->all(), $kind);
			$this->merge(array_intersect_key($normalized, array_flip(CandidateAddress::fields($kind))));
		}
	}

	/** The parts of one address; the hierarchy (kecamatan in kota in provinsi in negara) is checked with what is stored, see withValidator. */
	private function addressRules(string $kind): array
	{
		return [
			"kode_kecamatan_$kind" => ['nullable', 'string', Rule::exists('hr_master_2026.mst_kecamatan', 'kode')],
			"kecamatan_{$kind}_lainnya" => ['nullable', 'string', 'max:100'],
			"kode_kota_$kind" => ['nullable', 'string', Rule::exists('hr_master_2026.mst_kota', 'kode')],
			"kota_{$kind}_lainnya" => ['nullable', 'string', 'max:100'],
			"kode_provinsi_$kind" => ['nullable', 'string', Rule::exists('hr_master_2026.mst_provinsi', 'kode')],
			"provinsi_{$kind}_lainnya" => ['nullable', 'string', 'max:100'],
			"kode_pos_$kind" => ['nullable', 'string', 'max:10'],
			"kode_negara_$kind" => ['nullable', 'string', Rule::exists('hr_master_2026.mst_negara', 'kode')],
		];
	}

	/** Not the same KTP address: one must be sent or already stored. */
	public function withValidator(Validator $validator): void
	{
		$validator->after(function (Validator $validator) {
			if ($validator->errors()->any()) return;
			$stored = $this->routeCandidate()?->detail;
			$same = $this->has('alamat_ktp_sama') ? $this->input('alamat_ktp_sama') : $stored?->alamat_ktp_sama;
			$ktp = $this->has('alamat_ktp') ? $this->input('alamat_ktp') : $stored?->alamat_ktp;
			if ($same !== null && !filter_var($same, FILTER_VALIDATE_BOOLEAN) && blank($ktp)) {
				$validator->errors()->add('alamat_ktp', 'The KTP address is required when it is not the same as the current address.');
			}
			// the kecamatan in the kota in the provinsi in the negara: what is sent over what is stored
			foreach (CandidateAddress::KINDS as $kind) {
				$values = [];
				foreach (CandidateAddress::fields($kind) as $field) $values[$field] = $this->has($field) ? $this->input($field) : $stored?->{$field};
				foreach (CandidateAddress::errors($values, $kind) as $field => $message) $validator->errors()->add($field, $message);
			}
		});
	}
}
