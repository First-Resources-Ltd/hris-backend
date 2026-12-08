<?php

namespace App\Recruitment\Enums;

/**
 * Values of trn_candidate.tahap: the tab of the recruitment screen a candidate is in, one at a time. A candidate in process is in
 * the tab of the first unfinished step of their current stage (the step's own name); hired and closed are the results.
 */
enum CandidateStage: string
{
	case Screening = 'screening';
	case Interview = 'interview';
	case TechnicalTest = 'technical_test';
	case Psychotest = 'psychotest';
	case Offering = 'offering';
	case Mcu = 'mcu';
	case Onboarding = 'onboarding';
	case Hired = 'hired';
	case Closed = 'closed';

	/** The tab of a candidate waiting on this step. */
	public static function ofStep(RecruitmentStep $step): self
	{
		return self::tryFrom($step->value) ?? self::Screening;
	}
}
