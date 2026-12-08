<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Enums\CandidateAction;
use App\Recruitment\Enums\CandidateForm;
use App\Recruitment\Models\TrnCandidateModel;
use App\Recruitment\Support\CandidateHistory;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Portal 2 (/portal, candidate login token): the candidate fills in their own details. The token is resolved to the
 * candidate by ResolvePortalCandidate; detail and the four lists reuse the candidate controllers.
 */
class PortalController extends BaseController
{
	/** Profile fields the candidate sees about themselves. */
	private const PROFILE = [
		'kode', 'kode_talent_request', 'nama_depan', 'nama_belakang', 'no_hp', 'email', 'kode_domisili',
		'is_fresh_graduate', 'tahun_pengalaman', 'kode_posisi', 'portal_submitted_at',
	];

	/** GET /portal — the candidate's profile, detail and lists, whether the form is locked, and when the account expires. */
	public function show(TrnCandidateModel $candidate)
	{
		$candidate->load(['detail', 'families', 'trainings', 'jobExperiences', 'references']);

		return $this->jsonTrue(['data' => [
			...Arr::only($candidate->toArray(), self::PROFILE),
			'detail' => $candidate->detail,
			'families' => $candidate->families,
			'trainings' => $candidate->trainings,
			'job_experiences' => $candidate->jobExperiences,
			'references' => $candidate->references,
			'account_expired_at' => $candidate->account?->expired_at->format('Y-m-d H:i:s'),
		]]);
	}

	/**
	 * POST /portal/submit — submits the application form (the detail and the lists) for HR's review and locks it until HR sends it
	 * back. The form must be in the candidate's process and its stage open (409); the detail must be filled in (422); the lists may
	 * stay empty.
	 */
	public function submit(TrnCandidateModel $candidate)
	{
		$step = $candidate->stepOfForm(CandidateForm::ApplicationForm);
		// data.reason tells the career site which 409 it is (the messages are English only)
		if (!$step) return $this->jsonFalse(['message' => $this->forActor('The application form is not part of your process.'), 'data' => ['reason' => 'not_in_process']], 409);
		if (!$candidate->isInProcess()) return $this->jsonFalse(['message' => $this->forActor('Your process is over: this form can no longer change.'), 'data' => ['reason' => 'process_over']], 409);
		if ($candidate->stepBlockers($step)) return $this->jsonFalse(['message' => 'The application form is not open yet.', 'data' => ['reason' => 'not_open']], 409);
		// already sent and not returned (the portal locks the form then; HR's route checks it here)
		if ($candidate->portal_submitted_at !== null) return $this->jsonFalse(['message' => 'The application form has already been submitted.', 'data' => ['reason' => 'submitted']], 409);
		if (!$candidate->detail()->exists()) {
			return $this->jsonFalse($this->forActor('Please fill in your details before submitting.'), 422);
		}
		// HRIS's new-employee form needs these, so the profile must hold them before HR reviews it
		if ($missing = $candidate->hrisProfileMissing()) {
			return $this->jsonFalse(['message' => $this->forActor('Please complete your details before submitting.'), 'data' => ['missing' => $missing]], 422);
		}

		DB::transaction(function () use ($candidate, $step) {
			$candidate->update(['portal_submitted_at' => now(resolve('app_timezone'))]);
			CandidateHistory::log($candidate, CandidateAction::ProfileSubmitted);
			CandidateHistory::log($candidate, CandidateAction::FormSubmitted, $step, ['note' => CandidateForm::ApplicationForm->value]);
		});

		return $this->jsonTrue([
			'data' => Arr::only($candidate->refresh()->toArray(), ['portal_submitted_at']),
			'message' => $this->forActor('Your form has been submitted.'),
		]);
	}
}
