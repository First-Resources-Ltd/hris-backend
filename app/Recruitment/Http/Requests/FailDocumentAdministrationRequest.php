<?php

namespace App\Recruitment\Http\Requests;

use App\Recruitment\Support\CandidatePool;
use Illuminate\Validation\Rule;
/** POST /document-administrations/{id}/fail {alasan, pool?: release|blacklist}: HR fails the step. The reason is internal. */
class FailDocumentAdministrationRequest extends ApiRequest
{
	protected string $label = 'Fail document administration';

	public function rules(): array
	{
		return [
			'alasan' => ['required', 'string'],
			'pool' => ['nullable', 'string', Rule::in(CandidatePool::CHOICES)],
			// Release to Candidate Pool: why the person goes to the pool (a `pool` reason) and its notes (UAT 2026-11-30)
			'kode_alasan_pool' => ['required_if:pool,release', 'nullable', 'string', Rule::exists('talent_recruitment.mst_alasan', 'kode')->where('aktif', 1)->where('kategori', 'pool')],
			'catatan_pool' => ['nullable', 'string', 'max:1000'],
		];
	}

	public function after(): array
	{
		return [$this->reasonNoteRule('kode_alasan_pool', 'catatan_pool')];
	}
}
