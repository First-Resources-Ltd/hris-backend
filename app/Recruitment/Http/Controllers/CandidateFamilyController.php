<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Http\Requests\CandidateFamilyRequest;
use App\Recruitment\Models\TrnCandidateFamilyModel;

/** /candidates/{kode}/families */
class CandidateFamilyController extends CandidateChildController
{
	protected function model(): string
	{
		return TrnCandidateFamilyModel::class;
	}

	protected function request(): string
	{
		return CandidateFamilyRequest::class;
	}

	protected function label(): string
	{
		return 'Candidate family';
	}
}
