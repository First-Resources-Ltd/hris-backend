<?php

namespace App\Recruitment\Http\Requests;

use App\Recruitment\Support\CandidatePool;
use App\Recruitment\Enums\StepProgress;
use Illuminate\Validation\Rule;

/** POST /candidates/{kode}/steps/{tahapan}/result {hasil: passed|failed, kode_alasan?, catatan?, pool?: release|blacklist (failed only)}: HR's decision on screening, psychotest, interview, technical test or offering. */
class StepResultRequest extends ApiRequest
{
	protected string $label = 'Step result';

	public function rules(): array
	{
		return [
			'hasil' => ['required', Rule::in([StepProgress::Passed->value, StepProgress::Failed->value])],
			'kode_alasan' => ['nullable', 'string', Rule::exists('talent_recruitment.mst_alasan', 'kode')],
			// the screening notes on Confirm can be long and span lines (UAT 2026-12-01)
			'catatan' => ['nullable', 'string', 'max:10000'],
			// with a fail: also put the candidate in the candidate pool, or blacklist them (CandidatePool)
			'pool' => ['nullable', 'string', Rule::in(CandidatePool::CHOICES), 'prohibited_unless:hasil,failed'],
			// Release to Candidate Pool: why the person goes to the pool (a `pool` reason) and its notes (UAT 2026-11-30)
			'kode_alasan_pool' => ['required_if:pool,release', 'nullable', 'string', Rule::exists('talent_recruitment.mst_alasan', 'kode')->where('aktif', 1)->where('kategori', 'pool')],
			'catatan_pool' => ['nullable', 'string', 'max:1000'],
		];
	}

	public function after(): array
	{
		return [$this->reasonNoteRule(), $this->reasonNoteRule('kode_alasan_pool', 'catatan_pool')];
	}
}
