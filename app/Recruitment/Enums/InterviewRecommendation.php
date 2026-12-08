<?php

namespace App\Recruitment\Enums;

/** Values of trn_interview_interviewer.rekomendasi. */
enum InterviewRecommendation: string
{
	case Lanjut = 'lanjut';
	case TidakLanjut = 'tidak_lanjut';
	case Pertimbangkan = 'pertimbangkan';
}
