<?php

namespace App\Recruitment\Enums;

/**
 * Values of trn_candidate_step.tahapan: the steps HR can put on a candidate's list. Each step that is recorded
 * has its own table (interview: trn_interview, technical_test: trn_technical_test, mcu: trn_mcu,
 * document_administration: trn_document_administration); the rest have no table yet.
 */
enum RecruitmentStep: string
{
	case Screening = 'screening';
	case Interview = 'interview';
	case TechnicalTest = 'technical_test';
	case Psychotest = 'psychotest';
	case DocumentAdministration = 'document_administration';
	case Offering = 'offering';
	case Mcu = 'mcu';
	case Onboarding = 'onboarding';

	/** The steps a recruitment template may use (document administration is a form there, not a step). */
	public static function templateSteps(): array
	{
		return array_values(array_filter(self::cases(), fn(self $step) => $step !== self::DocumentAdministration));
	}
}
