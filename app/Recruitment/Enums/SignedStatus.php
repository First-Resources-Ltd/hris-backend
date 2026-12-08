<?php

namespace App\Recruitment\Enums;

/** Values of trn_offering_proposal.signed_status: the candidate's signed offer letter. */
enum SignedStatus: string
{
	case Uploaded = 'uploaded';
	case Rejected = 'rejected';
	case Approved = 'approved';
}
