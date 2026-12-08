<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Http\Requests\CandidateJobExperienceRequest;
use App\Recruitment\Models\TrnCandidateJobExperienceModel;

/** /candidates/{kode}/job-experiences */
class CandidateJobExperienceController extends CandidateChildController
{
	protected function model(): string
	{
		return TrnCandidateJobExperienceModel::class;
	}

	protected function request(): string
	{
		return CandidateJobExperienceRequest::class;
	}

	protected function label(): string
	{
		return 'Candidate job experience';
	}
}
