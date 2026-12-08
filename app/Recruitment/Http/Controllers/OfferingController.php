<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Enums\CandidateAction;
use App\Recruitment\Enums\OfferingProposalStatus;
use App\Recruitment\Enums\OfferingStatus;
use App\Recruitment\Enums\RecruitmentStep;
use App\Recruitment\Models\TrnCandidateModel;
use App\Recruitment\Models\TrnCnbProposalModel;
use App\Recruitment\Models\TrnOfferingModel;
use App\Recruitment\Support\CandidateHistory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Offering attempts for HR (trn_offering): start, read, cancel. The candidate's C&B form is read in CandidateCnbController.
 * The versions of the offer are in OfferingProposalController; the candidate's side in PortalOfferingController.
 * Every HR login may read everything.
 */
class OfferingController extends BaseController
{
	/** GET /candidates/{kode}/offerings — every attempt, newest first. */
	public function index(TrnCandidateModel $candidate)
	{
		$offerings = $candidate->offerings()->orderByDesc('id')->get()->map(fn($offering) => self::present($offering));

		return $this->jsonTrue(['data' => $offerings]);
	}

	/**
	 * POST /candidates/{kode}/offerings — start: offering on the step list, the candidate in process, and no open
	 * attempt.
	 */
	public function store(Request $request, TrnCandidateModel $candidate)
	{
		if (!$candidate->hasStep(RecruitmentStep::Offering)) {
			return $this->jsonFalse("The offering is not in this candidate's process.", 409);
		}
		if (!$candidate->isInProcess()) {
			return $this->jsonFalse("A candidate who is {$candidate->status_rekrutmen->value} cannot get an offering.", 409);
		}
		if ($response = $this->stepNotOpen($candidate, RecruitmentStep::Offering)) return $response;
		if ($candidate->latestOffering()?->isOpen()) {
			return $this->jsonFalse('This candidate already has an open offering.', 409);
		}
		if ($response = self::needsApprovedCnb($candidate->kode)) return $response;

		$nik = $this->nik($request);
		$offering = DB::transaction(function () use ($candidate, $nik) {
			$offering = $candidate->offerings()->create([
				'status' => OfferingStatus::Open, 'created_by' => $nik, 'updated_by' => $nik,
			]);
			CandidateHistory::log($candidate, CandidateAction::OfferingOpened, RecruitmentStep::Offering, ['reference' => $offering->id]);
			$candidate->recalculateRecruitmentStatus($nik);

			return $offering;
		});

		return $this->jsonTrue(['data' => self::present($offering), 'message' => 'Offering started successfully.']);
	}

	/** GET /offerings/{id} — with every version. */
	public function show(TrnOfferingModel $offering)
	{
		return $this->jsonTrue(['data' => self::present($offering)]);
	}

	/**
	 * POST /offerings/{id}/cancel — only while open. For a candidate in process it is refused while the latest version
	 * is approved or offered (an offer the candidate may be holding). Counts as not started.
	 */
	public function cancel(Request $request, TrnOfferingModel $offering)
	{
		if (!$offering->isOpen()) {
			return $this->jsonFalse("An offering that is {$offering->status->value} cannot be cancelled.", 409);
		}
		$latest = $offering->latestProposal()?->status;
		if ($offering->candidate->isInProcess() && in_array($latest, [OfferingProposalStatus::Approved, OfferingProposalStatus::Offered], true)) {
			return $this->jsonFalse("The latest version is {$latest->value}. Record the candidate's answer (negotiate or decline) instead.", 409);
		}

		$nik = $this->nik($request);
		DB::transaction(function () use ($offering, $nik) {
			CandidateHistory::log($offering->candidate, CandidateAction::OfferingCancelled, RecruitmentStep::Offering, ['reference' => $offering->id]);
			$offering->close(OfferingStatus::Cancelled, $nik);
		});

		return $this->jsonTrue(['data' => self::present($offering), 'message' => 'Offering cancelled successfully.']);
	}

	/** GET /offerings/{id}/proposal-suggestion — pre-fills for version 1 (position, location, report-to). */
	public function suggestion(TrnOfferingModel $offering)
	{
		return $this->jsonTrue(['data' => $offering->suggestion()]);
	}

	/** Why the offering cannot change (open, candidate in process), or null when it can. Shared with the versions. */
	/**
	 * An offer letter starts only after VP HR approved the candidate's latest C&B proposal (spec 2026-11-20-cnb-approval-design.md);
	 * 409 otherwise, null when allowed.
	 */
	public static function needsApprovedCnb(string $kodeCandidate)
	{
		$cnb = TrnCnbProposalModel::latestOf($kodeCandidate);
		if ($cnb?->status === TrnCnbProposalModel::STATUS_APPROVED) return null;

		return (new self)->jsonFalse($cnb
			? "The latest C&B proposal (version {$cnb->versi}) is not approved by VP HR yet."
			: 'There is no C&B proposal yet; payroll makes one and VP HR approves it first.', 409);
	}

	public static function cannotChange(TrnOfferingModel $offering): ?string
	{
		if (!$offering->isOpen()) return "An offering that is {$offering->status->value} can no longer change.";
		$candidate = $offering->candidate;

		return $candidate->isInProcess() ? null : "The offering of a candidate who is {$candidate->status_rekrutmen->value} can no longer change.";
	}

	/** The offering with its versions (plus name and birth date from the profile). */
	public static function present(TrnOfferingModel $offering): array
	{
		$offering->refresh()->load([
			'proposals' => fn($q) => $q->orderBy('versi'),
			'proposals.allowances', 'proposals.history.alasan', 'candidate.detail',
		]);
		$candidate = $offering->candidate;

		return [
			...$offering->makeHidden('candidate')->toArray(),
			'nama' => $candidate->fullName(),
			'tanggal_lahir' => $candidate->detail?->tanggal_lahir?->format('Y-m-d'),
		];
	}
}
