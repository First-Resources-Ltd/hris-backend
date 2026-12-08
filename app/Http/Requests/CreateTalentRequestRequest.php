<?php

namespace App\Http\Requests;

use App\Models\TrnTalentRequestModel as PTK;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * POST /talent_request: the Form PTK (sheet "New (2)") filled by the hiring manager in MSS. Same rules as
 * api-portal-recruitment TalentRequestStoreRequest. Position, department, location, grade and superior are not sent: they
 * come from the structure node (id_struktur_organisasi_detail).
 */
class CreateTalentRequestRequest extends FormRequest
{
	public function authorize(): bool
	{
		return true;
	}

	/**
	 * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
	 */
	public function rules(): array
	{
		// "<connection>.<table>": the connection is named after the database without the prefix
		$struktur_organisasi_detail = resolve('db_hr_master') . 'mst_struktur_organisasi_detail';
		$biodata = resolve('db_hr_master') . 'mst_biodata';
		$tipe_karyawan = resolve('db_hr_master') . 'mst_tipe_karyawan';

		return [
			'posisi_magang' => ['nullable', 'string', 'max:255'],
			// Kind of hire with check_so = 0: the position, a node below the requester's unit (GET /talent_request/intern_positions)
			'id_posisi_magang' => ['nullable', 'integer', Rule::exists($struktur_organisasi_detail, 'id')],
			// A. Request details. For an intern: the requester's own node (the unit), may be left out when they hold one
			'id_struktur_organisasi_detail' => ['nullable', 'integer', Rule::exists($struktur_organisasi_detail, 'id')],
			'tanggal_dibutuhkan' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
			'kategori_kebutuhan' => ['required', Rule::in(PTK::NEED_CATEGORIES)],
			'alasan_kebutuhan' => ['required', Rule::in(PTK::NEED_REASONS)],
			'alasan_permohonan' => ['required', 'string'],
			// Kind of hire: an active employee type in the master; is_ptk = 1 and check_so are checked in the controller
			'kode_tipe_karyawan' => ['required', Rule::exists($tipe_karyawan, 'kode')->where('aktif', 1)],
			'durasi_bulan' => ['nullable', 'integer', 'min:1', 'max:600'],
			'nik_digantikan' => ['required_if:alasan_kebutuhan,penggantian', 'nullable', 'string', 'max:10', Rule::exists($biodata, 'nik')],
			'keterangan_penggantian' => ['required_if:alasan_kebutuhan,penggantian', 'nullable', Rule::in(PTK::REPLACEMENT_REASONS)],
			'tanggal_terakhir_bekerja' => ['nullable', 'date_format:Y-m-d'],
			// Always budgeted: the empty seat itself comes from the structure budget (set by the server, not the form)
			'is_dianggarkan' => ['sometimes', 'boolean'],
			'is_rahasia' => ['required', 'boolean'],
			'is_diiklankan' => ['required', 'boolean'],
			// B. Scope of work
			'deskripsi_pekerjaan' => ['nullable', 'string'],
			// C. Competencies
			'kompetensi_wajib' => ['nullable', 'string'],
			'kompetensi_tambahan' => ['nullable', 'string'],
			'pendidikan_minimum' => ['nullable', Rule::in(PTK::EDUCATION_LEVELS)],
			'jurusan' => ['nullable', 'string', 'max:255'],
			'pengalaman_minimum_tahun' => ['required', 'numeric', 'min:0', 'max:99.9'],
			'status_pernikahan' => ['nullable', Rule::in(PTK::MARITAL_STATUSES)],
			'usia_min' => ['nullable', 'integer', 'min:15', 'max:99'],
			'usia_maks' => ['nullable', 'integer', 'min:15', 'max:99', 'gte:usia_min'],
			'preferensi_industri' => ['nullable', 'string'],
			'preferensi_wilayah' => ['nullable', 'string'],
			'preferensi_perusahaan_universitas' => ['nullable', 'string'],
			'informasi_lain' => ['nullable', 'string'],
			// Languages are optional; a language that is sent needs both levels
			'bahasa' => ['nullable', 'array', 'max:' . count(PTK::LANGUAGES)],
			'bahasa.*.bahasa' => ['required', 'distinct', Rule::in(PTK::LANGUAGES)],
			'bahasa.*.level_tertulis' => ['required', Rule::in(PTK::LANGUAGE_LEVELS)],
			'bahasa.*.level_lisan' => ['required', Rule::in(PTK::LANGUAGE_LEVELS)],
		];
	}

	public function withValidator(Validator $validator): void
	{
		$validator->after(function (Validator $validator) {
			// The two reason fields say the same thing and must agree
			$pairs = ['penggantian' => 'penggantian', 'posisi_baru' => 'penambahan'];
			$reason = $this->input('alasan_kebutuhan');
			if (isset($pairs[$reason]) && in_array($this->input('kategori_kebutuhan'), PTK::NEED_CATEGORIES, true) && $pairs[$reason] !== $this->input('kategori_kebutuhan')) {
				$validator->errors()->add('kategori_kebutuhan', __('request_messages.kategori_kebutuhan_must_be_value_when_alasan_kebutuhan_is_value_5700fd', ['arg1' => ($pairs[$reason]), 'arg2' => ($reason)]));
			}
		});
	}

	public function messages(): array
	{
		return ['nik_digantikan.exists' => __('request_messages.the_person_replaced_must_be_an_employee_in_the_biodata_710f4a')];
	}
}
