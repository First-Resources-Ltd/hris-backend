<?php

namespace App\Recruitment\Enums;

/** Values of trn_applied_candidate.status. The HR pipeline is CandidateStatus on trn_candidate. */
enum AppliedCandidateStatus: string
{
	case Applied = 'applied';
	case Shortlisted = 'shortlisted';
	/** Rejected by the recruiter, with a reason (UAT 2026-11-30); can still be saved to the candidate pool. */
	case Rejected = 'rejected';
}
