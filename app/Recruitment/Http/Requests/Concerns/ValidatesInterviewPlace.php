<?php

namespace App\Recruitment\Http\Requests\Concerns;

use App\Recruitment\Models\TrnInterviewModel;
use Illuminate\Validation\Validator;

/**
 * An interview is either offline (lokasi) or online (link), never both and never neither.
 * Checked on the resulting row: the base session's values overlaid with what the request sends.
 */
trait ValidatesInterviewPlace
{
	protected function interviewPlaceRule(?TrnInterviewModel $base): \Closure
	{
		return function (Validator $validator) use ($base) {
			if ($validator->errors()->isNotEmpty()) return;

			$value = fn(string $field) => $this->exists($field) ? $this->input($field) : $base?->{$field};
			$hasLokasi = filled($value('lokasi'));
			$hasLink = filled($value('link'));

			if ($hasLokasi === $hasLink) {
				$validator->errors()->add('lokasi', 'Fill in exactly one of lokasi (offline) or link (online).');
			}
		};
	}
}
