<?php

namespace App\Recruitment\Http\Requests;

use App\Recruitment\Enums\EducationLevel;
use App\Recruitment\Models\TrnJobVacancyModel;
use App\Recruitment\Models\TrnTalentRequestModel;
use Illuminate\Validation\Rule;

/**
 * POST /apply (public): a candidate applies to a posted, open vacancy (isOpenVacancy) with the Candidate Profile Form and their CV.
 * Status, aktif and cv_url are set by the server, so they are not accepted here.
 */
class ApplyRequest extends ApiRequest
{
	protected string $label = 'Application';

	/** Age the career site accepts, the same range the site checks. */
	public const MIN_AGE = 17;
	public const MAX_AGE = 65;

	public function rules(): array
	{
		$today = now(resolve('app_timezone'));

		return [
			'kode_talent_request' => [
				'required', 'string', 'max:13',
				Rule::exists('talent_recruitment.trn_talent_request', 'kode')->where('aktif', 1)->whereNull('canceled_at'),
				// only a vacancy the career site shows: the same rule as GET /jobs
				function (string $attribute, mixed $value, \Closure $fail) {
					if (!self::isOpenVacancy((string)$value)) $fail('This position is not open for applications.');
				},
			],
			'nama_depan' => ['required', 'string', 'max:100'],
			'nama_belakang' => ['nullable', 'string', 'max:100'],
			'no_hp' => ['required', 'string', 'max:20'],
			'email' => ['required', 'email', 'max:100'],
			'tanggal_lahir' => ['required', 'date_format:Y-m-d',
				'before_or_equal:' . $today->copy()->subYears(self::MIN_AGE)->toDateString(),
				'after:' . $today->copy()->subYears(self::MAX_AGE + 1)->toDateString()],
			'kode_domisili' => ['required', 'string', Rule::exists('hr_master_2026.mst_provinsi', 'kode')],
			'is_fresh_graduate' => ['sometimes', 'boolean'],
			// only the level here; the school and years are asked in the application form (Portal 2)
			'pendidikan_terakhir' => ['required', Rule::enum(EducationLevel::class)],
			'tahun_pengalaman' => ['required', 'numeric', 'min:0', 'max:999.9'],
			// the last position (UAT 2026-11-30): kode_posisi from GET /posisi, or the typed text under "Others"; one of them unless
			// a fresh graduate (back by UAT 50, 2026-11-27)
			'posisi_pengalaman' => [Rule::requiredIf(fn() => !$this->boolean('is_fresh_graduate') && blank($this->input('kode_posisi'))), 'nullable', 'string', 'max:100'],
			// the last company, with the position (recruitment redesign 2026-11-29); optional so older career-site builds still apply
			'perusahaan_terakhir' => ['sometimes', 'nullable', 'string', 'max:150'],
			'kode_posisi' => ['nullable', 'string', Rule::exists('hr_master_2026.mst_posisi', 'kode')],
			// "how did you hear about us": one of GET /source-info
			'kode_sumber_kandidat' => ['required', 'string',
				Rule::exists('talent_recruitment.mst_sumber_kandidat', 'kode')->where('aktif', true)->where('tampil_di_portal', true)],
			'cv' => ['required', 'file', 'mimes:pdf', 'max:2048'],
		];
	}

	/**
	 * Whether a PTK can be applied to: its vacancy is posted to the career site and open today (as GET /jobs lists it): not
	 * confidential, to be advertised, not cancelled, still active, and today between tanggal_aktif and tanggal_nonaktif.
	 */
	public static function isOpenVacancy(string $kodeTalentRequest): bool
	{
		$today = now(resolve('app_timezone'))->toDateString();

		return TrnTalentRequestModel::whereKey($kodeTalentRequest)
			->where('aktif', 1)->whereNull('canceled_at')->where('is_rahasia', 0)->where('is_diiklankan', 1)
			->exists()
			&& TrnJobVacancyModel::where('kode_talent_request', $kodeTalentRequest)
				->whereNotNull('posted_at')
				->whereDate('tanggal_aktif', '<=', $today)
				->whereDate('tanggal_nonaktif', '>=', $today)
				->exists();
	}

	public function messages(): array
	{
		return [
			'kode_talent_request.exists' => 'This position is not open for applications.',
			'tanggal_lahir.before_or_equal' => 'The applicant must be at least ' . self::MIN_AGE . ' years old.',
			'tanggal_lahir.after' => 'The applicant must be at most ' . self::MAX_AGE . ' years old.',
			'posisi_pengalaman.required' => 'The last position is required unless the applicant is a fresh graduate: pick one, or type it under Others.',
			'kode_sumber_kandidat.exists' => 'The source is not one of the options.',
			'cv.mimes' => 'The CV must be a PDF file.',
			'cv.max' => 'The CV may not be larger than 2 MB.',
		];
	}
}
