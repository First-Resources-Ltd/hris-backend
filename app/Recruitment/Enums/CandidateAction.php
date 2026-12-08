<?php

namespace App\Recruitment\Enums;

/** Values of trn_candidate_history.aksi: everything that changes a candidate's process, shown on the timeline. */
enum CandidateAction: string
{
	// the candidate as a whole
	case Picked = 'picked';
	case ReturnedFromPool = 'returned_from_pool'; // a released candidate processed again for the same PTK from the candidate pool
	case StepsChanged = 'steps_changed';
	case CvSentToUser = 'cv_sent_to_user';
	case ConfirmedByUser = 'confirmed_by_user';
	case Released = 'released';
	case Blacklisted = 'blacklisted';
	case Withdrawn = 'withdrawn';
	case StatusChanged = 'status_changed';
	case AccountGenerated = 'account_generated';
	case AccountExtended = 'account_extended';
	case ProfileSubmitted = 'profile_submitted';

	// the process: HR's decision on a step without a table, and the forms
	case StepResultRecorded = 'step_result_recorded';
	case FormSubmitted = 'form_submitted';
	case FormConfirmed = 'form_confirmed';
	case FormRejected = 'form_rejected';
	case CostRecorded = 'cost_recorded';

	// screening sent to the PTK's users, decided by one of them in MSS (actor `user`)
	case ScreeningSentToManager = 'screening_sent_to_manager';
	case ScreeningApprovedByManager = 'screening_approved_by_manager';
	case ScreeningRejectedByManager = 'screening_rejected_by_manager';
	case ScreeningSentToUser = 'screening_sent_to_user';
	case ScreeningApprovedByUser = 'screening_approved_by_user';
	case ScreeningLevel1ApprovedByUser = 'screening_level1_approved_by_user'; // approval 1 only: approval 2 is still needed
	case ScreeningRejectedByUser = 'screening_rejected_by_user';
	case ScreeningReviewCancelled = 'screening_review_cancelled';

	// interview
	case InterviewScheduled = 'interview_scheduled';
	case InterviewRescheduled = 'interview_rescheduled';
	case InterviewDone = 'interview_done';
	case InterviewCancelled = 'interview_cancelled';

	// technical test
	case TechnicalTestAssigned = 'technical_test_assigned';
	case TechnicalTestAnswered = 'technical_test_answered';
	case TechnicalTestAssessed = 'technical_test_assessed';
	case TechnicalTestCancelled = 'technical_test_cancelled';

	// MCU
	case McuScheduled = 'mcu_scheduled';
	case McuRescheduled = 'mcu_rescheduled';
	case McuResultRecorded = 'mcu_result_recorded';
	case McuResultCorrected = 'mcu_result_corrected';
	case McuSecondOpinion = 'mcu_second_opinion';
	case McuCancelled = 'mcu_cancelled';
	case McuLetterIssued = 'mcu_letter_issued';
	case McuLetterReissued = 'mcu_letter_reissued';
	case JoinDateChanged = 'join_date_changed';

	// document administration
	case DocumentRequestOpened = 'document_request_opened';
	case DocumentRequestPassed = 'document_request_passed';
	case DocumentUploaded = 'document_uploaded';
	case DocumentApproved = 'document_approved';
	case DocumentRejected = 'document_rejected';
	case DocumentRequestFailed = 'document_request_failed';
	case DocumentRequestCancelled = 'document_request_cancelled';

	// offering
	case OfferingOpened = 'offering_opened';
	case OfferingCancelled = 'offering_cancelled';
	case CnbFormSubmitted = 'cnb_form_submitted';
	case CnbFormReopened = 'cnb_form_reopened';
	// payroll takes the recruiter's confirmation back to edit the C&B form, and edits / adds its lines (UAT 2026-12-02)
	case CnbFormUnconfirmed = 'cnb_form_unconfirmed';
	case CnbFormEditedByPayroll = 'cnb_form_edited_by_payroll';
	// payroll's confirmation after the recruiter's (UAT 2026-12-03); CnbFormUnconfirmed then takes payroll's own one back
	case CnbFormConfirmedByPayroll = 'cnb_form_confirmed_by_payroll';
	case ProposalSubmitted = 'proposal_submitted';
	case ProposalApproved = 'proposal_approved';
	case ProposalRevisionRequested = 'proposal_revision_requested';
	case ProposalRejected = 'proposal_rejected';
	case OfferMade = 'offer_made';
	case OfferNegotiated = 'offer_negotiated';
	case OfferDeclined = 'offer_declined';
	case OfferLetterUploaded = 'offer_letter_uploaded';
	case SignedLetterUploaded = 'signed_letter_uploaded';
	case SignedLetterApproved = 'signed_letter_approved';
	case SignedLetterRejected = 'signed_letter_rejected';

	// onboarding
	case OnboardingOpened = 'onboarding_opened';
	case OnboardingPosted = 'onboarding_posted';
	case OnboardingCancelled = 'onboarding_cancelled';
	case OnboardingFailed = 'onboarding_failed';
	case OnboardingTransferred = 'onboarding_transferred';
	case ContractLetterIssued = 'contract_letter_issued';
	case ContractLetterReissued = 'contract_letter_reissued';

	/** English label for the timeline; the frontend translates it. */
	public function label(): string
	{
		return ucfirst(str_replace('_', ' ', $this->value));
	}
}
