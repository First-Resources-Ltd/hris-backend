<?php

namespace App\Recruitment\Support;

use App\Recruitment\Enums\InterviewerRole;
use App\Recruitment\Enums\InterviewStatus;
use App\Recruitment\Enums\McuResult;
use App\Recruitment\Enums\OfferingProposalStatus;
use App\Recruitment\Enums\OfferingStatus;
use App\Recruitment\Enums\RecruitmentStep;
use App\Recruitment\Enums\ScreeningReviewStatus;
use App\Recruitment\Models\TrnCandidateFormModel;
use App\Recruitment\Models\TrnCandidateModel;

/**
 * The checklist inside one step of a candidate and who the step waits on (recruitment redesign 2026-11-29). The gate checks are
 * the ones HR's Pass needs (POST /candidates/{kode}/steps/{tahapan}/result answers 422 {missing} with their keys); the other
 * checks only show the progress (interview scheduled, C&B proposal approved, letter sent, MCU letter, CV sent to the user).
 *
 * who: me (the recruiter), user (the PTK's users in MSS or the interviewer), candidate, cnb (the C&B approvers), payroll.
 */
class StepChecklist
{
	public const ME = 'me';
	public const USER = 'user';
	/** The Recruitment Asst. Manager / Manager (recruitment_shortlist.approve), UAT 2026-11-30. */
	public const MANAGER = 'manager';
	public const CANDIDATE = 'candidate';
	public const CNB = 'cnb';
	public const PAYROLL = 'payroll';

	/**
	 * @return list<array{key: string, label: string, done: bool, gate: bool, who: string, what: string}>
	 */
	public static function of(TrnCandidateModel $candidate, RecruitmentStep $step): array
	{
		$checks = [];
		$add = function (string $key, string $label, bool $done, string $who, string $what, bool $gate = true) use (&$checks): void {
			$checks[] = ['key' => $key, 'label' => $label, 'done' => $done, 'gate' => $gate, 'who' => $who, 'what' => $what];
		};

		if ($step === RecruitmentStep::Screening) {
			$review = ScreeningReview::latest($candidate);
			$add('cv_sent', 'CV sent to user', $review?->released_at !== null, self::ME, 'Pass or Fail the CV', false);
			$add('user_approved', 'User approved', $review?->status === ScreeningReviewStatus::Approved, self::USER, 'Approve the CV in MSS', false);
		}

		if ($step === RecruitmentStep::Interview) {
			$interview = $candidate->interviews()->whereIn('status', [InterviewStatus::Scheduled->value, InterviewStatus::Done->value])
				->orderByDesc('id')->first();
			$add('scheduled', $interview?->waktu_mulai ? 'Scheduled ' . \Carbon\Carbon::parse($interview->waktu_mulai)->format('j M') : 'Scheduled',
				$interview !== null, self::ME, 'Schedule the interview', false);
			$add('interview_form_hr', 'HR form', (bool) $interview?->formComplete(InterviewerRole::Hr), self::ME, 'Fill the HR interview form');
			$add('interview_form_user', 'User form', (bool) $interview?->formComplete(InterviewerRole::User), self::USER, 'Fill the user interview form');
			$add('interview_form_review', 'User form approved', (bool) $interview?->userFormApproved(), self::USER, 'Approve the user interview form');
			$add('poh', 'Point of hire', $candidate->kode_poh !== null, self::ME, 'Set the point of hire');
		}

		if ($step === RecruitmentStep::TechnicalTest) {
			$add('technical_test_result', 'Result uploaded', $candidate->technicalTestResults()->exists(), self::ME, 'Upload the technical test result');
		}

		if ($step === RecruitmentStep::Psychotest) {
			$attempt = CandidatePsikotes::attempt($candidate);
			$progress = $attempt?->testProgress() ?? [];
			$add('psikotes_account', 'Account sent', $attempt !== null, self::ME, 'Send the psychotest account', false);
			$add('psikotes', 'Test done', $progress && !in_array(false, $progress, true), self::CANDIDATE, 'Finish the psychotest');
		}

		// the forms the recruitment template puts on the step (C&B form, application form, administration form, ...)
		foreach ($candidate->forms()->where('tahapan', $step->value)->get() as $form) {
			$status = $candidate->formStatus($form);
			$label = RecruitmentFormCatalog::kindLabel($form->jenis_form?->value);
			[$who, $what] = match ($status) {
				'submitted' => [self::ME, "Review the $label"],
				TrnCandidateFormModel::REJECTED => [self::CANDIDATE, "Fix the $label"],
				default => [self::CANDIDATE, "Fill the $label"],
			};
			$add($form->jenis_form?->value ?? $form->kode_form, $label, $status === TrnCandidateFormModel::CONFIRMED, $who, $what);
			// the C&B form is confirmed twice, the recruiter first and then payroll (UAT 2026-12-03)
			if ($form->jenis_form === \App\Recruitment\Enums\CandidateForm::CnbForm) {
				$add('cnb_form_payroll', "$label (payroll)", (bool) $candidate->cnb?->isPayrollConfirmed(), self::PAYROLL, "Confirm the $label");
			}
		}

		if ($step === RecruitmentStep::Offering) {
			$offering = $candidate->latestOffering();
			$proposal = $offering?->latestProposal();
			$approved = in_array($proposal?->status, [OfferingProposalStatus::Approved, OfferingProposalStatus::Offered,
				OfferingProposalStatus::Accepted, OfferingProposalStatus::Negotiated], true);
			$sent = in_array($proposal?->status, [OfferingProposalStatus::Offered, OfferingProposalStatus::Accepted], true);
			// the offering (proposal, letter, signed letter) is payroll's C&B work; the recruiter only reviews the C&B form (UAT 2026-12-01)
			$add('proposal_approved', 'Proposal approved', $approved,
				$proposal?->status === OfferingProposalStatus::Submitted ? self::CNB : self::PAYROLL,
				$proposal?->status === OfferingProposalStatus::Submitted ? 'Approve the C&B proposal' : 'Send the C&B proposal', false);
			$add('letter_sent', 'Letter sent', $sent, self::PAYROLL, 'Send the offering letter', false);
			$add('offering', 'Offer accepted', $offering?->status === OfferingStatus::Passed,
				$proposal?->status === OfferingProposalStatus::Accepted ? self::PAYROLL : self::CANDIDATE,
				$proposal?->status === OfferingProposalStatus::Accepted ? 'Approve the signed letter' : 'Sign the offering letter');
		}

		if ($step === RecruitmentStep::Mcu) {
			$mcu = $candidate->latestMcu();
			$add('mcu_letter', 'MCU letter', $mcu !== null, self::ME, 'Send the MCU letter', false);
			$add('mcu_result', 'Result fit', in_array($mcu?->hasil, [McuResult::Fit, McuResult::FitWithNote], true),
				$mcu ? self::CANDIDATE : self::ME, $mcu ? 'Do the MCU' : 'Send the MCU letter');
		}

		if ($step === RecruitmentStep::Onboarding) {
			$onboarding = $candidate->latestOnboarding();
			$add('cost_submitted', 'Cost submitted', $onboarding?->cost_submitted_at !== null, self::ME, 'Submit the onboarding cost', false);
			$add('sent_to_hris', 'Sent to HRIS', $onboarding?->transferred_at !== null, self::PAYROLL, 'Send the new employee to HRIS', false);
		}

		// the required recruitment costs of this step (mst_recruitment_cost)
		if (CandidateCosts::missing($candidate, $step)) {
			$add('recruitment_cost', 'Recruitment cost', false, self::ME, 'Fill the recruitment cost');
		}

		return $checks;
	}

	/**
	 * The keys HR's Pass is missing (the 422 {missing} of the step result), in the order the checks are listed.
	 *
	 * @return list<string>
	 */
	public static function missing(TrnCandidateModel $candidate, RecruitmentStep $step): array
	{
		return array_values(array_map(fn($c) => $c['key'], array_filter(self::of($candidate, $step), fn($c) => $c['gate'] && !$c['done'])));
	}

	/**
	 * Who the step waits on now and for what: {who, what}. The screening review in MSS comes first; else the first open check in
	 * the step's order; else HR's own decision.
	 *
	 * @param list<array{key: string, label: string, done: bool, gate: bool, who: string, what: string}> $checks
	 * @return array{who: string, what: string}
	 */
	public static function waiting(TrnCandidateModel $candidate, RecruitmentStep $step, array $checks): array
	{
		if ($step === RecruitmentStep::Screening) {
			$review = ScreeningReview::latest($candidate);
			if ($review?->status === ScreeningReviewStatus::WaitingManager) return ['who' => self::MANAGER, 'what' => 'Recruitment manager approves the CV in the Shortlist'];
			if ($review?->status === ScreeningReviewStatus::RejectedManager) return ['who' => self::ME, 'what' => 'Manager sent the CV back: send it again or Fail'];
			if ($review?->status === ScreeningReviewStatus::Pending) return ['who' => self::USER, 'what' => 'Approve the CV in MSS'];
			if ($review?->status === ScreeningReviewStatus::Rejected) return ['who' => self::ME, 'what' => 'User rejected the CV: send it again or Fail'];
		}
		// a psikotes retest request waits for the recruitment manager (UAT 2026-11-30)
		if ($step === RecruitmentStep::Psychotest && \App\Recruitment\Models\TrnPsikotesRetestRequestModel::pendingFor($candidate->kode)) {
			return ['who' => self::MANAGER, 'what' => 'Recruitment manager approves the psikotes retest'];
		}
		// the first open check in the step's order (the screening review checks were answered above)
		foreach ($checks as $check) {
			if ($check['done'] || in_array($check['key'], ['cv_sent', 'user_approved'], true)) continue;

			return ['who' => $check['who'], 'what' => $check['what']];
		}

		return match ($step) {
			RecruitmentStep::Screening => ['who' => self::ME, 'what' => 'Pass or Fail the CV'],
			RecruitmentStep::DocumentAdministration => ['who' => self::ME, 'what' => 'Finish the document check'],
			RecruitmentStep::Onboarding => ['who' => self::PAYROLL, 'what' => 'Pass the onboarding'],
			default => ['who' => self::ME, 'what' => 'Pass or Fail ' . strtolower(str_replace('_', ' ', $step->value))],
		};
	}

	/**
	 * What the list shows for each step the candidate is working on: [{tahapan, who, what, checks: [{key, label, done}]}].
	 *
	 * @return list<array<string, mixed>>
	 */
	public static function forCandidate(TrnCandidateModel $candidate): array
	{
		if (!$candidate->isInProcess()) return [];

		return array_map(function (RecruitmentStep $step) use ($candidate) {
			$checks = self::of($candidate, $step);

			return [
				'tahapan' => $step->value,
				...self::waiting($candidate, $step, $checks),
				'checks' => array_map(fn($c) => ['key' => $c['key'], 'label' => $c['label'], 'done' => $c['done']], $checks),
			];
		}, $candidate->currentSteps());
	}
}
