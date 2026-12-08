<?php

namespace App\Recruitment\Enums;

/** Values of trn_interview_interviewer.peran: which side the interviewer scores for. */
enum InterviewerRole: string
{
	case Hr = 'hr';
	case User = 'user';
}
