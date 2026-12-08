<?php

namespace App\Recruitment\Enums;

/** Values of trn_offering.status: one offering attempt. Only an open offering can change; the others are final. */
enum OfferingStatus: string
{
	case Open = 'open';
	case Passed = 'passed';
	case Failed = 'failed';
	case Cancelled = 'cancelled';

	public function progress(): StepProgress
	{
		return match ($this) {
			self::Open => StepProgress::InProgress,
			self::Passed => StepProgress::Passed,
			self::Failed => StepProgress::Failed,
			// a cancelled offering counts as not started, so HR can start a new one
			self::Cancelled => StepProgress::NotStarted,
		};
	}
}
