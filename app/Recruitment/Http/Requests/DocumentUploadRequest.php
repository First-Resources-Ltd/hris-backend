<?php

namespace App\Recruitment\Http\Requests;

/**
 * Upload of one document (multipart): by the candidate through Portal 2, or by HR for them. One file, PDF/JPG/PNG,
 * at most 5 MB. approve (HR only, default true) approves HR's upload at once; Portal 2 ignores it. data (JSON) = the
 * document's data (App\Recruitment\Support\DocumentData): required from the candidate for a document that has fields, optional for HR.
 */
class DocumentUploadRequest extends ApiRequest
{
	protected string $label = 'Document upload';

	/** Upload limit in KB (5 MB). */
	public const MAX_FILE_KB = 5120;

	public function rules(): array
	{
		return [
			'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:' . self::MAX_FILE_KB],
			'approve' => ['sometimes', 'boolean'],
			'data' => ['nullable'],
		];
	}

	public function messages(): array
	{
		return [
			'file.mimes' => 'The document must be a PDF, JPG or PNG file.',
			'file.max' => 'The document may not be larger than 5 MB.',
		];
	}
}
