<?php

namespace App\Recruitment\Enums;

/** Values of trn_offering_proposal_history.aksi: everything done to a version, with its reason when there is one. */
enum OfferingAction: string
{
	case Submitted = 'submitted';
	case Approved = 'approved';
	case RevisionRequested = 'revision_requested';
	case Rejected = 'rejected';
	case Offered = 'offered';
	case Negotiated = 'negotiated';
	case Declined = 'declined';
	case LetterUploaded = 'letter_uploaded';
	case SignedUploaded = 'signed_uploaded';
	case SignedApproved = 'signed_approved';
	case SignedRejected = 'signed_rejected';

	/** The same action as the candidate's timeline shows it. */
	public function toCandidateAction(): CandidateAction
	{
		return match ($this) {
			self::Submitted => CandidateAction::ProposalSubmitted,
			self::Approved => CandidateAction::ProposalApproved,
			self::RevisionRequested => CandidateAction::ProposalRevisionRequested,
			self::Rejected => CandidateAction::ProposalRejected,
			self::Offered => CandidateAction::OfferMade,
			self::Negotiated => CandidateAction::OfferNegotiated,
			self::Declined => CandidateAction::OfferDeclined,
			self::LetterUploaded => CandidateAction::OfferLetterUploaded,
			self::SignedUploaded => CandidateAction::SignedLetterUploaded,
			self::SignedApproved => CandidateAction::SignedLetterApproved,
			self::SignedRejected => CandidateAction::SignedLetterRejected,
		};
	}
}
