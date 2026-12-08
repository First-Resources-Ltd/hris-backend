<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Http\Requests\CandidateTrainingRequest;
use App\Recruitment\Models\TrnCandidateTrainingModel;

/** /candidates/{kode}/trainings */
class CandidateTrainingController extends CandidateChildController
{
	protected function model(): string
	{
		return TrnCandidateTrainingModel::class;
	}

	protected function request(): string
	{
		return CandidateTrainingRequest::class;
	}

	protected function label(): string
	{
		return 'Candidate training';
	}
}
