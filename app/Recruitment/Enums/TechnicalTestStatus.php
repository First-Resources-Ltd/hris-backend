<?php

namespace App\Recruitment\Enums;

/** Values of trn_technical_test.status. Only an open test (assigned or submitted) can change. */
enum TechnicalTestStatus: string
{
	case Assigned = 'assigned';
	case Submitted = 'submitted';
	case Passed = 'passed';
	case Failed = 'failed';
	case Cancelled = 'cancelled';

	public function isOpen(): bool
	{
		return $this === self::Assigned || $this === self::Submitted;
	}

	public function progress(): StepProgress
	{
		return match ($this) {
			self::Assigned, self::Submitted => StepProgress::InProgress,
			self::Passed => StepProgress::Passed,
			self::Failed => StepProgress::Failed,
			// a cancelled test counts as not started, so HR can assign a new one
			self::Cancelled => StepProgress::NotStarted,
		};
	}
}
