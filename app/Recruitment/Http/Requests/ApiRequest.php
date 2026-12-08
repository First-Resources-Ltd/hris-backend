<?php

namespace App\Recruitment\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Base for this API's form requests. Keeps the {success, message, data} error shape with HTTP 400,
 * and lets one request class serve both create (POST) and update (PUT/PATCH).
 */
abstract class ApiRequest extends FormRequest
{
	/** Name used in the validation error message, e.g. "Candidate". */
	protected string $label = 'Request';

	public function authorize(): bool
	{
		return true;
	}

	protected function isCreate(): bool
	{
		return $this->isMethod('POST');
	}

	/** "required" when creating, "sometimes" when updating, so updates can send only the changed fields. */
	protected function requiredOnCreate(): string
	{
		return $this->isCreate() ? 'required' : 'sometimes';
	}

	/** The candidate of the route: {candidate} on HR's routes, the one ResolvePortalCandidate put first on /portal routes. */
	protected function routeCandidate(): ?\App\Recruitment\Models\TrnCandidateModel
	{
		foreach ($this->route()?->parameters() ?? [] as $value) {
			if ($value instanceof \App\Recruitment\Models\TrnCandidateModel) return $value;
		}

		return null;
	}

	/**
	 * A reason that needs notes (mst_alasan.wajib_catatan, e.g. "Lainnya") cannot be sent without them. For the requests that take
	 * a reason: `after()` returns it, or `withValidator()` adds it. Skipped when the reason itself is already invalid.
	 */
	protected function reasonNoteRule(string $reasonField = 'kode_alasan', string $noteField = 'catatan'): \Closure
	{
		return function (Validator $validator) use ($reasonField, $noteField) {
			if ($validator->errors()->has($reasonField)) return;
			$kode = $this->input($reasonField);
			if (blank($kode) || filled(is_string($this->input($noteField)) ? trim($this->input($noteField)) : $this->input($noteField))) return;
			if (\App\Recruitment\Models\MstAlasanModel::query()->whereKey($kode)->value('wajib_catatan')) {
				$validator->errors()->add($noteField, 'This reason needs notes: write the reason in the notes.');
			}
		};
	}

	protected function failedValidation(Validator $validator): void
	{
		throw new HttpResponseException(response()->json([
			'success' => false,
			'message' => "{$this->label} validation failed.",
			'data' => $validator->errors()->getMessages(),
		], 400));
	}
}
