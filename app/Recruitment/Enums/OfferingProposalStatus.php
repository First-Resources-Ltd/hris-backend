<?php

namespace App\Recruitment\Enums;

/**
 * Values of trn_offering_proposal.status: one version of the offer.
 * draft -> submitted (VP HR) -> approved | revision_requested | rejected;
 * approved -> offered (letter) | negotiated | declined; offered -> accepted | negotiated | declined.
 */
enum OfferingProposalStatus: string
{
	case Draft = 'draft';
	case Submitted = 'submitted';
	case RevisionRequested = 'revision_requested';
	case Rejected = 'rejected';
	case Approved = 'approved';
	case Negotiated = 'negotiated';
	case Declined = 'declined';
	case Offered = 'offered';
	case Accepted = 'accepted';

	/** A new version may follow this one (or there is none yet). */
	public function allowsNextVersion(): bool
	{
		return $this === self::RevisionRequested || $this === self::Negotiated;
	}
}
