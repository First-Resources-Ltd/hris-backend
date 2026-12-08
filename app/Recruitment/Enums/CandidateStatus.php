<?php

namespace App\Recruitment\Enums;

/** Values of trn_candidate.status. A candidate only moves forward; there is no way back. */
enum CandidateStatus: string
{
	case ReviewedByHr = 'reviewed_by_hr';
	case WaitingUserReview = 'waiting_user_review';
	case ConfirmedByUser = 'confirmed_by_user';
	case Released = 'released';

	/**
	 * Allowed next statuses: picked -> CV sent to the user -> confirmed, and release from any stage
	 * (a confirmed candidate who fails or withdraws from a later step can still go to the talent pool).
	 * The release endpoint adds its own rules on top (see CandidateController::release).
	 */
	public function canMoveTo(self $next): bool
	{
		return in_array($next, match ($this) {
			self::ReviewedByHr => [self::WaitingUserReview, self::Released],
			self::WaitingUserReview => [self::ConfirmedByUser, self::Released],
			self::ConfirmedByUser => [self::Released],
			self::Released => [],
		}, true);
	}
}
