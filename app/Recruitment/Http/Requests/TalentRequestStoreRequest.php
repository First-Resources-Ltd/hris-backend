<?php

namespace App\Recruitment\Http\Requests;

use App\Recruitment\Support\TalentRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * POST /talent-requests: a new PTK, the fields of the PTK form (sheet "New (2)", sections A to C). The slot is required for a
 * new position; a replacement takes it from the person leaving (nik_digantikan), and id_struktur_organisasi_detail is then
 * only needed when that person holds several. jumlah_kebutuhan is not taken: it is TalentRequest::HEADCOUNT.
 */
class TalentRequestStoreRequest extends ApiRequest
{
	protected string $label = 'PTK';

	public function rules(): array
	{
		$hrMaster = 'hr_master_2026.';
		$today = now(resolve('app_timezone'))->toDateString();

		return [
			'id_struktur_organisasi_detail' => ['required_if:alasan_kebutuhan,posisi_baru', 'nullable', 'integer', Rule::exists($hrMaster . 'mst_struktur_organisasi_detail', 'id')],
			// optional: the recruitment template of the PTK's candidates (else its recruiter's, else the default)
			'kode_recruitment_template' => ['nullable', 'string', Rule::exists('talent_recruitment.mst_recruitment_template', 'kode')->where('aktif', 1)],
			'tanggal_dibutuhkan' => ['required', 'date_format:Y-m-d', "after_or_equal:$today"],
			'kategori_kebutuhan' => ['required', Rule::in(TalentRequest::NEED_CATEGORIES)],
			'alasan_kebutuhan' => ['required', Rule::in(TalentRequest::NEED_REASONS)],
			'alasan_permohonan' => ['required', 'string'],
			// a kind of hire HRIS allows for a PTK (is_ptk = 1); filing here takes a vacant slot, so it must be one with check_so = 1
			// (a kind outside the structure budget, check_so = 0, is filed in ESS)
			'kode_tipe_karyawan' => ['required', Rule::exists($hrMaster . 'mst_tipe_karyawan', 'kode')->where('is_ptk', 1)->where('aktif', 1),
				function (string $attribute, mixed $value, \Closure $fail) use ($hrMaster) {
					$checkSo = DB::table(resolve('db_prefix') . $hrMaster . 'mst_tipe_karyawan')->where('kode', $value)->value('check_so');
					if ($checkSo !== null && (int) $checkSo === 0) {
						$fail('This kind of hire is outside the org structure: file it in ESS.');
					}
				}],
			'durasi_bulan' => ['nullable', 'integer', 'min:1', 'max:600'],
			'nik_digantikan' => ['required_if:alasan_kebutuhan,penggantian', 'nullable', 'string', 'max:10', Rule::exists($hrMaster . 'mst_biodata', 'nik')],
			'keterangan_penggantian' => ['required_if:alasan_kebutuhan,penggantian', 'nullable', Rule::in(TalentRequest::REPLACEMENT_REASONS)],
			'tanggal_terakhir_bekerja' => ['nullable', 'date_format:Y-m-d'],
			'is_dianggarkan' => ['required', 'boolean'],
			'is_rahasia' => ['required', 'boolean'],
			'is_diiklankan' => ['required', 'boolean'],
			'deskripsi_pekerjaan' => ['nullable', 'string'],
			'kompetensi_wajib' => ['nullable', 'string'],
			'kompetensi_tambahan' => ['nullable', 'string'],
			'pendidikan_minimum' => ['nullable', Rule::in(TalentRequest::EDUCATION_LEVELS)],
			'jurusan' => ['nullable', 'string', 'max:255'],
			'pengalaman_minimum_tahun' => ['required', 'numeric', 'min:0', 'max:99.9'],
			'status_pernikahan' => ['nullable', Rule::in(TalentRequest::MARITAL_STATUSES)],
			'usia_min' => ['nullable', 'integer', 'min:15', 'max:99'],
			'usia_maks' => ['nullable', 'integer', 'min:15', 'max:99', 'gte:usia_min'],
			'preferensi_industri' => ['nullable', 'string'],
			'preferensi_wilayah' => ['nullable', 'string'],
			'preferensi_perusahaan_universitas' => ['nullable', 'string'],
			'informasi_lain' => ['nullable', 'string'],
			// languages are optional, depending on the job; a language that is sent needs both levels
			'bahasa' => ['nullable', 'array', 'max:' . count(TalentRequest::LANGUAGES)],
			'bahasa.*.bahasa' => ['required', 'distinct', Rule::in(TalentRequest::LANGUAGES)],
			'bahasa.*.level_tertulis' => ['required', Rule::in(TalentRequest::LANGUAGE_LEVELS)],
			'bahasa.*.level_lisan' => ['required', Rule::in(TalentRequest::LANGUAGE_LEVELS)],
		];
	}

	public function withValidator(Validator $validator): void
	{
		$validator->after(function (Validator $validator) {
			// the two reason fields say the same thing and must agree
			$pairs = ['penggantian' => 'penggantian', 'posisi_baru' => 'penambahan'];
			$reason = $this->input('alasan_kebutuhan');
			if (isset($pairs[$reason]) && in_array($this->input('kategori_kebutuhan'), TalentRequest::NEED_CATEGORIES, true) && $pairs[$reason] !== $this->input('kategori_kebutuhan')) {
				$validator->errors()->add('kategori_kebutuhan', "kategori_kebutuhan must be {$pairs[$reason]} when alasan_kebutuhan is $reason.");
			}
		});
	}

	public function messages(): array
	{
		return [
			'nik_digantikan.exists' => 'The person replaced must be an employee in the biodata.',
			'kode_tipe_karyawan.exists' => 'This kind of hire cannot be requested in a PTK (HRIS: Allow PTK is off or it is inactive).',
		];
	}
}
