<?php

namespace App\Recruitment\Http\Requests;

use App\Recruitment\Models\MstLabModel;

/**
 * POST /candidates/{kode}/mcus and POST /mcus/{id}/second-opinion: schedule an MCU.
 * PATCH /mcus/{id}: change a scheduled MCU. tanggal may be in the past, for an MCU that already took place.
 * kode_lab must be an active lab, except that a PATCH may keep the MCU's own lab after it was deactivated.
 */
class McuRequest extends ApiRequest
{
	protected string $label = 'MCU';

	public function rules(): array
	{
		$required = $this->requiredOnCreate();

		return [
			'tanggal' => [$required, 'date_format:Y-m-d H:i:s'],
			'kode_lab' => [$required, 'string', function (string $attribute, $value, \Closure $fail) {
				$lab = MstLabModel::find($value);
				if (!$lab) {
					$fail('The selected lab does not exist.');
				} elseif (!$lab->aktif && ($this->isCreate() || $value !== $this->route('mcu')?->kode_lab)) {
					$fail('The selected lab is inactive.');
				}
			}],
			'alamat' => ['nullable', 'string'],
		];
	}
}
