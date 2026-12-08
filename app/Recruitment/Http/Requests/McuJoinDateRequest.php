<?php

namespace App\Recruitment\Http\Requests;

/** PATCH /candidates/{kode}/join-date {tanggal_bergabung}: the join date updated at the MCU step; null goes back to the offer's. */
class McuJoinDateRequest extends ApiRequest
{
	protected string $label = 'Join date';

	public function rules(): array
	{
		return [
			'tanggal_bergabung' => ['present', 'nullable', 'date_format:Y-m-d', 'after_or_equal:' . now(resolve('app_timezone'))->toDateString()],
		];
	}

	public function messages(): array
	{
		return ['tanggal_bergabung.after_or_equal' => 'The join date cannot be before today.'];
	}
}
