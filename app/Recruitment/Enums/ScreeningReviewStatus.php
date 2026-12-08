<?php

namespace App\Recruitment\Enums;

/** Values of trn_candidate_screening_review.status. Only a pending review changes; the other statuses are final. */
enum ScreeningReviewStatus: string
{
	/** HR confirmed; waiting for the Recruitment Asst. Manager / Manager before it goes to the users (UAT 2026-11-30). */
	case WaitingManager = 'waiting_manager';
	/** Sent back by the manager with a reason: HR may send it again or Fail (final for this review). */
	case RejectedManager = 'rejected_manager';
	case Pending = 'pending';
	case Approved = 'approved';
	case Rejected = 'rejected';
	case Cancelled = 'cancelled';
}
