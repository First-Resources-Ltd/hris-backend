<?php

namespace App\Recruitment\Http\Requests;

/**
 * One file (multipart, file) for an offering: a pay slip or the signed letter (PDF, JPG or PNG), or the offer letter
 * HR uploads (PDF only). At most 5 MB.
 */
class OfferingUploadRequest extends ApiRequest
{
	protected string $label = 'Offering file';

	/** Upload limit in KB (5 MB). */
	public const MAX_FILE_KB = 5120;

	private function isLetter(): bool
	{
		return $this->route()?->getActionMethod() === 'uploadLetter';
	}

	public function rules(): array
	{
		return [
			'file' => ['required', 'file', $this->isLetter() ? 'mimes:pdf' : 'mimes:pdf,jpg,jpeg,png', 'max:' . self::MAX_FILE_KB],
			// a pay slip goes to its slot: 1 = the latest month, 2 = the month before (UAT 2026-11-30)
			...($this->route()?->getActionMethod() === 'uploadPayslip'
				? ['urutan' => ['required', 'integer', 'in:' . implode(',', \App\Recruitment\Models\TrnCandidateCnbPayslipModel::SLOTS)]] : []),
		];
	}

	public function messages(): array
	{
		return [
			'file.mimes' => $this->isLetter() ? 'The offer letter must be a PDF file.' : 'The file must be a PDF, JPG or PNG file.',
			'file.max' => 'The file may not be larger than 5 MB.',
		];
	}
}
