<?php

namespace App\Recruitment\Http\Requests;

/** /hubungan */
class MstHubunganRequest extends MasterDataRequest
{
	protected string $label = 'Hubungan';

	protected function table(): string
	{
		return 'mst_hubungan';
	}
}
