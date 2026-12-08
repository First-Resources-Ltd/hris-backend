<?php

namespace App\Recruitment\Enums;

/** Values of trn_candidate.sumber: where the candidate came from. */
enum CandidateSource: string
{
	case CareerPortal = 'career_portal';
	case ManualInput = 'manual_input';
	case CandidatePool = 'candidate_pool';
}
