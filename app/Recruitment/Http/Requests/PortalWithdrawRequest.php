<?php

namespace App\Recruitment\Http\Requests;

/** POST /portal/withdraw: the candidate's own reason, kept in the history. */
class PortalWithdrawRequest extends ApiRequest
{
	protected string $label = 'Withdrawal';

	public function rules(): array
	{
		return ['alasan' => ['required', 'string', 'min:3', 'max:255']];
	}
}
