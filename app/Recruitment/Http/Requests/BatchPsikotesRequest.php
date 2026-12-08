<?php

namespace App\Recruitment\Http\Requests;

/** /psikotes/batches: a psikotes session, the tests it includes (is_*) and the emails registered as its participants. */
class BatchPsikotesRequest extends ApiRequest
{
	protected string $label = 'Batch psikotes';

	/** The tests a batch can include; tinyint 0/1 columns of mst_batch_peserta. */
	public const TESTS = ['is_cfit', 'is_papi', 'is_kraeplin', 'is_ist_ra', 'is_ist_zr'];

	public function rules(): array
	{
		$required = $this->requiredOnCreate();

		return [
			'nama' => [$required, 'string', 'max:100'],
			'deskripsi' => ['nullable', 'string'],
			...array_fill_keys(self::TESTS, [$required, 'boolean']),
			'tanggal_awal' => [$required, 'date'],
			'tanggal_akhir' => ['nullable', 'date', 'after_or_equal:tanggal_awal'],
			// present, not required: an empty list is allowed (a batch can be created first and filled by PATCH)
			'email' => [$this->isCreate() ? 'present' : 'sometimes', 'array'],
			'email.*' => ['email', 'max:100', 'distinct'],
		];
	}

	/** The batch's own columns (without the emails), the test flags stored as 0/1. */
	public function batchAttributes(): array
	{
		$attributes = collect($this->validated())->except('email')->all();

		foreach (array_intersect(self::TESTS, array_keys($attributes)) as $test) {
			$attributes[$test] = (int) $this->boolean($test);
		}

		return $attributes;
	}
}
