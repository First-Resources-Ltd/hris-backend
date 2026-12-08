<?php

namespace App\Recruitment\Http\Requests;

use App\Recruitment\Models\TrnCandidateJobExperienceModel;
use Illuminate\Contracts\Validation\Validator;

/** /candidates/{kode}/job-experiences */
class CandidateJobExperienceRequest extends ApiRequest
{
	protected string $label = 'Candidate job experience';

	public function rules(): array
	{
		return [
			'nama_perusahaan' => [$this->requiredOnCreate(), 'string', 'max:150'],
			// the free-text period is replaced by two months (HRIS needs dates); old rows keep theirs
			'periode' => ['prohibited'],
			'tanggal_mulai' => ['nullable', 'date_format:Y-m'],
			'tanggal_selesai' => ['nullable', 'date_format:Y-m'],
			'lokasi_kerja' => ['nullable', 'string', 'max:150'],
			'posisi_terakhir' => ['nullable', 'string', 'max:100'],
			'posisi_dalam_struktur' => ['nullable', 'string', 'max:150'],
			'tanggung_jawab' => ['nullable', 'string', 'max:5000'],
			'alasan_keluar' => ['nullable', 'string', 'max:255'],
		];
	}

	public function messages(): array
	{
		return ['periode.prohibited' => 'The period is no longer accepted: send tanggal_mulai and tanggal_selesai (YYYY-MM).'];
	}

	/**
	 * The row as it will be after this request (stored values + the sent ones) needs a start month and a job title (HRIS
	 * requires both); neither month in the future, the end not before the start.
	 */
	public function withValidator(Validator $validator): void
	{
		$validator->after(function (Validator $validator) {
			if ($validator->errors()->any()) return;
			$stored = $this->isCreate() ? null : TrnCandidateJobExperienceModel::where('kode_candidate', $this->routeCandidate()?->kode)->find($this->route('id'));
			$value = fn(string $key) => $this->has($key) ? $this->input($key) : $stored?->$key;
			$start = $value('tanggal_mulai');
			$end = $value('tanggal_selesai');
			$thisMonth = now(resolve('app_timezone'))->format('Y-m');

			if (blank($start)) $validator->errors()->add('tanggal_mulai', 'The start month is required.');
			if (blank($value('posisi_terakhir'))) $validator->errors()->add('posisi_terakhir', 'The job title is required.');
			if (filled($start) && $start > $thisMonth) $validator->errors()->add('tanggal_mulai', 'The start month cannot be in the future.');
			if (filled($end) && $end > $thisMonth) $validator->errors()->add('tanggal_selesai', 'The end month cannot be in the future.');
			if (filled($start) && filled($end) && $end < $start) $validator->errors()->add('tanggal_selesai', 'The end month cannot be before the start month.');
		});
	}
}
