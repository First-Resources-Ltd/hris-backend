<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class VacantPositionsRequest extends FormRequest
{
	public function authorize(): bool
	{
		return true;
	}

	/**
	 * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
	 */
	public function rules(): array
	{
		return [
			'search' => ['sometimes', 'nullable', 'string', 'max:100'],
			'page' => ['sometimes', 'integer', 'min:1'],
			'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
		];
	}
}
