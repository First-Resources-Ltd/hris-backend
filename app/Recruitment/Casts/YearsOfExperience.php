<?php

namespace App\Recruitment\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * Years of experience are stored as decimal(x,1) but shown without a trailing ".0": 5, not 5.0 (5.5 stays 5.5).
 */
class YearsOfExperience implements CastsAttributes
{
	public function get(Model $model, string $key, mixed $value, array $attributes): int|float|null
	{
		if ($value === null) {
			return null;
		}
		$number = (float) $value;

		return floor($number) === $number ? (int) $number : $number;
	}

	public function set(Model $model, string $key, mixed $value, array $attributes): ?string
	{
		return $value === null ? null : (string) round((float) $value, 1);
	}
}
