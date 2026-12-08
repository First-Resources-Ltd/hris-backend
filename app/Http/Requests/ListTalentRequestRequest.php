<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListTalentRequestRequest extends FormRequest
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
			'state' => ['sometimes', Rule::in(['pending', 'approved', 'closed', 'canceled'])],
			'scope' => ['sometimes', Rule::in(['mine', 'approver'])],
			'waiting_me' => ['sometimes', 'boolean'],
			'aktif' => ['sometimes', 'boolean'],
			'page' => ['sometimes', 'integer', 'min:1'],
			'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
		];
	}
}
