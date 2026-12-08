<?php

namespace App\Recruitment\Http\Requests;

use App\Recruitment\Models\TrnTalentPoolModel;
use Illuminate\Validation\Rule;

/**
 * POST /talent-pools (manual input) and PUT/PATCH /talent-pools/{id}.
 * The id is generated, and blacklisting has its own endpoints because it applies to every row with the email.
 */
class TalentPoolRequest extends ApiRequest
{
	protected string $label = 'Talent pool';

	public function rules(): array
	{
		$required = $this->requiredOnCreate();

		return [
			'nama_jabatan_ptk' => [$required, 'string', 'max:100'],
			'nama_organisasi_ptk' => [$required, 'string', 'max:100'],
			'talent_request_id' => ['nullable', 'string', 'max:13'],
			'nama' => [$required, 'string', 'max:200'],
			// the email identifies a blacklisted person, so it cannot be changed after the row is created
			'email' => $this->isCreate() ? ['required', 'email', 'max:100'] : ['prohibited'],
			'no_hp' => ['nullable', 'string', 'max:20'],
			// the same person is recognised by KTP number + birth date as well as by email; both or neither
			'no_identitas' => ['nullable', 'string', 'max:30'],
			'tanggal_lahir' => [$required, 'date_format:Y-m-d', 'before:today'],
			// why the person goes to the pool: a `pool` reason (UAT 2026-11-30)
			'kode_alasan' => [$this->isCreate() ? 'required' : 'sometimes', 'string', Rule::exists('talent_recruitment.mst_alasan', 'kode')->where('aktif', 1)->where('kategori', 'pool')],
			'catatan' => ['nullable', 'string', 'max:1000'],
			'is_manual_input' => ['sometimes', 'boolean'],
			'active' => ['sometimes', 'boolean'],
			// the profile, the same fields as the career-site application (UAT 2026-11-30); required when typed in by hand
			'nama_depan' => [$required, 'string', 'max:100'],
			'nama_belakang' => ['nullable', 'string', 'max:100'],
			'kode_domisili' => [$required, 'string', Rule::exists('hr_master_2026.mst_provinsi', 'kode')],
			'kode_sumber_kandidat' => [$required, 'string', Rule::exists('talent_recruitment.mst_sumber_kandidat', 'kode')->where('aktif', true)],
			'pendidikan_terakhir' => [$required, Rule::enum(\App\Recruitment\Enums\EducationLevel::class)],
			'is_fresh_graduate' => ['sometimes', 'boolean'],
			'tahun_pengalaman' => [$required, 'numeric', 'min:0', 'max:999.9'],
			'kode_posisi' => ['nullable', 'string', Rule::exists('hr_master_2026.mst_posisi', 'kode')],
			'posisi_pengalaman' => [Rule::requiredIf(fn() => $this->isCreate() && !$this->boolean('is_fresh_graduate') && blank($this->input('kode_posisi'))), 'nullable', 'string', 'max:100'],
			'perusahaan_terakhir' => ['nullable', 'string', 'max:150'],
			'cv' => [$this->isCreate() ? 'required' : 'sometimes', 'file', 'mimes:pdf', 'max:2048'],
		];
	}

	/**
	 * The email is stored lowercased and trimmed, and the KTP number cleaned (letters and digits only, upper case), so the
	 * blacklist lookup matches regardless of how they were typed.
	 */
	protected function prepareForValidation(): void
	{
		// the name is the first and last name, as on the career site
		if ($this->filled('nama_depan')) {
			$this->merge(['nama' => trim($this->input('nama_depan') . ' ' . $this->input('nama_belakang'))]);
		}
		if (is_string($this->email)) {
			$this->merge(['email' => strtolower(trim($this->email))]);
		}
		if ($this->has('no_identitas') && (is_string($this->no_identitas) || $this->no_identitas === null)) {
			$this->merge(['no_identitas' => TrnTalentPoolModel::normaliseIdentity($this->no_identitas)]);
		}
	}

	/** The KTP number and the birth date come together: judged on the stored row plus what is sent, so a partial PUT works. */
	public function withValidator($validator): void
	{
		$validator->after($this->reasonNoteRule());
		$validator->after(function ($validator) {
			$row = $this->isCreate() ? null : $this->route('talentPool');
			$noIdentitas = $this->has('no_identitas') ? $this->input('no_identitas') : $row?->no_identitas;
			$tanggalLahir = $this->has('tanggal_lahir') ? $this->input('tanggal_lahir') : $row?->tanggal_lahir?->format('Y-m-d');

			// a KTP number needs the birth date (the person is recognised by both); a birth date alone is part of the profile
			if (!($noIdentitas === null || $noIdentitas === '') && ($tanggalLahir === null || $tanggalLahir === '')) {
				$validator->errors()->add('tanggal_lahir', 'Send the birth date with the KTP number.');
			}
		});
	}
}
