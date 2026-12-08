<?php

namespace App\Recruitment\Http\Requests;

/**
 * PUT /candidates/{kode}/internal-equity {rows: [{kelompok, keterangan, gp?, tp?}]}: a candidate's Internal Equity read from payroll's
 * Excel template (the screen reads the file). It replaces that candidate's rows; GP + TP is worked out, never sent.
 */
class InternalEquityRequest extends ApiRequest
{
	protected string $label = 'Internal Equity';

	public function rules(): array
	{
		$money = ['nullable', 'numeric', 'min:0', 'max:9999999999999'];

		return [
			'rows' => ['required', 'array', 'min:1', 'max:2000'],
			'rows.*.kelompok' => ['required', 'string', 'max:150'],
			'rows.*.keterangan' => ['required', 'string', 'max:30'],
			'rows.*.gp' => $money,
			'rows.*.tp' => $money,
		];
	}

	public function messages(): array
	{
		return [
			'rows.required' => 'The file has no rows.',
			'rows.*.kelompok.required' => 'Every row needs its group (Kelompok).',
			'rows.*.keterangan.required' => 'Every row needs its figure (Keterangan: Min, Max, Median, 75%).',
		];
	}
}
