<?php

namespace App\Recruitment\Enums;

/**
 * The forms a recruitment template can put on a step (mst_recruitment_template_step_form.jenis_form). Fixed: each form has its own
 * screens. The profile form comes from the application (Portal 1); the other three are filled in Portal 2. There is no "candidate
 * data" form: everything it asked is already in the profile form and the application form (the user's call, 2026-11-19).
 */
enum CandidateForm: string
{
	case AdministrationForm = 'administration_form';
	case ApplicationForm = 'application_form';
	case CnbForm = 'cnb_form';
	case ProfileForm = 'profile_form';
}
