<?php

namespace App\Recruitment\Enums;

/**
 * Values of trn_onboarding.status. A draft is being prepared, posted has its NIK fixed. Cancelling a draft gives cancelled;
 * cancelling a posted one (e.g. no-show on the first day) gives failed. failed and cancelled are final.
 */
enum OnboardingStatus: string
{
	case Draft = 'draft';
	case Posted = 'posted';
	case Failed = 'failed';
	case Cancelled = 'cancelled';

	public function progress(): StepProgress
	{
		return match ($this) {
			self::Draft => StepProgress::InProgress,
			self::Posted => StepProgress::Passed,
			self::Failed => StepProgress::Failed,
			// a cancelled draft counts as not started, so HR can open a new one
			self::Cancelled => StepProgress::NotStarted,
		};
	}

	/** Whether the onboarding can still change (draft or posted). */
	public function isOpen(): bool
	{
		return $this === self::Draft || $this === self::Posted;
	}
}
