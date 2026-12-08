<?php

namespace App\Recruitment\Enums;

/** Values of trn_document_administration.status. Only an open request can change; the others are final. */
enum DocumentAdministrationStatus: string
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
			// a cancelled request counts as not started, so HR can start a new one
			self::Cancelled => StepProgress::NotStarted,
		};
	}
}
