<?php

namespace App\Recruitment\Enums;

/** Progress of one step on a candidate's list, read from the latest row of that step's table. Not stored. */
enum StepProgress: string
{
	case NotStarted = 'not_started';
	case InProgress = 'in_progress';
	case Passed = 'passed';
	case Failed = 'failed';
}
