<?php

namespace App\Recruitment\Http\Requests;

use App\Recruitment\Support\CandidatePool;
use App\Recruitment\Enums\AlasanKategori;
use Illuminate\Validation\Rule;

/** POST /onboardings/{id}/reject {kode_alasan, catatan?, pool?: release|blacklist}: the reason must be an active general reason. */
class OnboardingCancelRequest extends ApiRequest
{
	protected string $label = 'Onboarding cancellation';

	public function rules(): array
	{
		return [
			'kode_alasan' => ['required', 'string', Rule::exists('talent_recruitment.mst_alasan', 'kode')
				->where('aktif', 1)->where('kategori', AlasanKategori::Umum->value)],
			'catatan' => ['nullable', 'string'],
			'pool' => ['nullable', 'string', Rule::in(CandidatePool::CHOICES)],
			// Release to Candidate Pool: why the person goes to the pool (a `pool` reason) and its notes (UAT 2026-11-30)
			'kode_alasan_pool' => ['required_if:pool,release', 'nullable', 'string', Rule::exists('talent_recruitment.mst_alasan', 'kode')->where('aktif', 1)->where('kategori', 'pool')],
			'catatan_pool' => ['nullable', 'string', 'max:1000'],
		];
	}

	public function messages(): array
	{
		return ['kode_alasan.exists' => 'The reason must be an active general reason.'];
	}

	public function after(): array
	{
		return [$this->reasonNoteRule(), $this->reasonNoteRule('kode_alasan_pool', 'catatan_pool')];
	}
}
