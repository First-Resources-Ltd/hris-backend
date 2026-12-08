<?php

namespace App\Recruitment\Enums;

/** Values of trn_candidate_detail.jenjang (hr_master has no master table for education level). */
enum EducationLevel: string
{
	case SmaSmk = 'SMA/SMK';
	case D3 = 'D3';
	case D4 = 'D4';
	case S1 = 'S1';
	case S2 = 'S2';
	case S3 = 'S3';
}
