<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Http\Requests\CandidateCheckRequest;
use App\Recruitment\Support\CandidateIdentity;

/** Duplicate and blacklist check by KTP number + birth date, before HR enters someone by hand. */
class CandidateIdentityController extends BaseController
{
	/**
	 * POST /applied-candidates/check {no_identitas, tanggal_lahir, email?} -> {status: new|exists|blacklisted, candidate?, reason?}.
	 * Any HR login. Nothing is written, and the answer never contains the KTP number or the birth date.
	 */
	public function check(CandidateCheckRequest $request)
	{
		return $this->jsonTrue(['data' => CandidateIdentity::check($request->validated('email'), $request->validated('no_identitas'), $request->validated('tanggal_lahir'))]);
	}
}
