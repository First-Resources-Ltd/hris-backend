<?php

namespace App\Recruitment\Enums;

/** Values of trn_interview.status. Only a scheduled interview can change; every other status is final. */
enum InterviewStatus: string
{
	case Scheduled = 'scheduled';
	case Done = 'done';
	case Rescheduled = 'rescheduled';
	case Cancelled = 'cancelled';
	case NoShow = 'no_show';

	/** Rescheduled is set only by the reschedule endpoint, which also creates the replacement session. */
	public function canMoveTo(self $next): bool
	{
		return $this === self::Scheduled && in_array($next, [self::Done, self::Cancelled, self::NoShow], true);
	}
}
