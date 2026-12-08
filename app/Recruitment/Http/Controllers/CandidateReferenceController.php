<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Http\Requests\CandidateReferenceRequest;
use App\Recruitment\Models\TrnCandidateReferenceModel;

/** /candidates/{kode}/references */
class CandidateReferenceController extends CandidateChildController
{
	protected function model(): string
	{
		return TrnCandidateReferenceModel::class;
	}

	protected function request(): string
	{
		return CandidateReferenceRequest::class;
	}

	protected function label(): string
	{
		return 'Candidate reference';
	}
}
