<?php

namespace App\Recruitment\Enums;

/**
 * Values of trn_candidate.status_rekrutmen: the summary over the candidate's step list.
 * failed and completed are worked out from the steps, withdrawn is set by the withdraw endpoint.
 * failed and withdrawn are final; completed reopens when HR adds a step.
 */
enum RecruitmentStatus: string
{
	case InProcess = 'in_process';
	case Failed = 'failed';
	case Withdrawn = 'withdrawn';
	case Completed = 'completed';
}
