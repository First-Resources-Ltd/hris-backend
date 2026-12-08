<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Support\StepChecklist;
use App\Recruitment\Enums\CandidateAction;
use App\Recruitment\Enums\RecruitmentStep;
use App\Recruitment\Enums\StepProgress;
use App\Recruitment\Http\Requests\StepResultRequest;
use App\Recruitment\Models\TrnCandidateModel;
use App\Recruitment\Models\TrnCandidateStepModel;
use App\Recruitment\Support\CandidatePool;
use App\Recruitment\Support\CandidateHistory;
use App\Recruitment\Support\CandidateCosts;
use App\Recruitment\Support\ScreeningReview;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * A candidate's process (trn_candidate_step, copied from the PTK's recruitment template at the pick): the steps in stages, each
 * with its forms. HR no longer chooses the steps. Each step is read from its own table; screening and psychotest have none, so HR
 * passes or fails them here.
 */
class CandidateStepController extends BaseController
{
	/**
	 * GET /candidates/{kode}/steps (also /process) — status_rekrutmen, the current tab (tahap), the steps being worked on and the
	 * stages: [{urutan, open, passed, steps: [{tahapan, progress, own_progress, latest_id, forms: [...]}]}].
	 */
	public function index(TrnCandidateModel $candidate)
	{
		return $this->jsonTrue(['data' => $this->process($candidate)]);
	}

	/**
	 * POST /candidates/{kode}/steps/{tahapan}/result {hasil: passed|failed, kode_alasan?, catatan?} — HR's decision on screening,
	 * psychotest or interview. The step's stage must be open (409 {missing}), the candidate in process and the step undecided (409).
	 * Passing it needs every form on it confirmed, for the interview both interview forms (HR and user) submitted on the latest
	 * scheduled or done session, for the technical test at least one result file and for the MCU a fit latest MCU (422 {missing}). Passing the interview confirms the candidate by user. A failed
	 * step fails the candidate.
	 */
	public function result(StepResultRequest $request, TrnCandidateModel $candidate, string $tahapan)
	{
		$step = RecruitmentStep::tryFrom($tahapan);
		if (!$step || !in_array($step, TrnCandidateStepModel::RESULT_BY_HR, true)) {
			return $this->jsonFalse('Only screening, psychotest, interview, technical test, offering and MCU are passed or failed here; the other steps follow their own records.', 404);
		}
		$row = $candidate->steps()->where('tahapan', $step->value)->first();
		if (!$row) return $this->jsonFalse("The $tahapan step is not in this candidate's process.", 404);

		$data = $request->validated();

		if (!$candidate->isInProcess()) return $this->jsonFalse("A candidate who is {$candidate->status_rekrutmen->value} can no longer change their steps.", 409);
		if ($row->hasil !== null) return $this->jsonFalse("The $tahapan step has already been decided ({$row->hasil->value}).", 409);
		if ($step === RecruitmentStep::Interview && $candidate->confirmed_at !== null) {
			return $this->jsonFalse('The interview step has already been decided (passed).', 409);
		}
		if ($response = $this->stepNotOpen($candidate, $step)) return $response;
		// screening sent to the PTK's users: only they decide it now (HR cannot take over)
		if ($step === RecruitmentStep::Screening && ScreeningReview::pending($candidate)) {
			return $this->jsonFalse(['message' => 'Screening is waiting for the approval of the PTK users; only they can decide it.', 'data' => ['reason' => 'waiting_user']], 409);
		}
		// screening Pass = the recruiter's Confirm: it goes to the Shortlist, where the manager picks the users (UAT 2026-12-01)
		$confirmScreening = $step === RecruitmentStep::Screening && $data['hasil'] === StepProgress::Passed->value;
		$catatanScreening = null;
		if ($confirmScreening) {
			// the recruiter's screening notes for the recruitment manager (UAT 2026-12-01): required, internal (never sent to MSS).
			// Since UAT 2026-12-02 they are the notes kept on the applicant (Prescreen, then the screening step); a `catatan` sent
			// with the Confirm replaces them first. The review keeps a copy: that is what the Shortlist shows.
			if (array_key_exists('catatan', $data) && $data['catatan'] !== null) {
				$candidate->appliedCandidate?->update(['catatan_screening' => trim($data['catatan']) ?: null, 'updated_by' => $this->nik($request)]);
			}
			$catatanScreening = trim((string) $candidate->appliedCandidate?->catatan_screening);
			if (mb_strlen($catatanScreening) < 10) {
				return response()->json(['success' => false, 'message' => 'Write the screening notes first (at least 10 characters).',
					'data' => ['catatan' => ['Write the screening notes first (at least 10 characters).']]], 422);
			}
			if (!$candidate->kode_talent_request) {
				return response()->json(['success' => false, 'message' => 'The candidate has no PTK.', 'data' => ['missing' => ['ptk']]], 422);
			}
		}
		if ($data['hasil'] === StepProgress::Passed->value) {
			// the step's checklist (forms, interview forms, result file, psikotes, offer, MCU, costs): App\Recruitment\Support\StepChecklist
			$open = StepChecklist::missing($candidate, $step);
			if ($open) return response()->json(['success' => false, 'message' => 'Complete the checklist of this step first.', 'data' => ['missing' => $open]], 422);
		}

		$nik = $this->nik($request);
		if ($confirmScreening) {
			// the CV waits in the Shortlist; the step passes when one of the users picked there approves in MSS
			$sent = DB::transaction(function () use ($candidate, $nik, $catatanScreening) {
				$locked = TrnCandidateModel::whereKey($candidate->kode)->lockForUpdate()->first();
				if (ScreeningReview::pending($locked)) return false;
				ScreeningReview::open($locked, $nik, $catatanScreening);
				$locked->refreshStage();

				return true;
			});
			if (!$sent) return $this->jsonFalse(['message' => 'Screening is already waiting for an approval.', 'data' => ['reason' => 'waiting_user']], 409);

			return $this->jsonTrue(['data' => $this->process($candidate->refresh()), 'message' => 'The CV waits in the Shortlist for the Recruitment Asst. Manager / Manager.']);
		}

		DB::transaction(function () use ($candidate, $row, $step, $data, $nik) {
			$row->update([
				'hasil' => $data['hasil'], 'kode_alasan' => $data['kode_alasan'] ?? null, 'catatan' => $data['catatan'] ?? null,
				'diputuskan_by' => $nik, 'diputuskan_at' => now(resolve('app_timezone')), 'updated_by' => $nik,
			]);
			CandidateHistory::log($candidate, CandidateAction::StepResultRecorded, $step, ['reason' => $data['kode_alasan'] ?? null, 'note' => $data['catatan'] ?? null]);
			// the interview passes through confirmed_at, like the joint interview report does
			if ($step === RecruitmentStep::Interview && $data['hasil'] === StepProgress::Passed->value) {
				$candidate->confirmByUser($nik);
			} else {
				$candidate->recalculateRecruitmentStatus($nik);
			}
			// a fail may also move the candidate to the candidate pool, or blacklist them (UAT 2026-11-27)
			if ($data['hasil'] === StepProgress::Failed->value) {
				CandidatePool::fromChoice($data['pool'] ?? null, $candidate, $data['kode_alasan'] ?? null, $data['catatan'] ?? null, $nik, $data['kode_alasan_pool'] ?? null, $data['catatan_pool'] ?? null);
			}
		});

		return $this->jsonTrue(['data' => $this->process($candidate->refresh()), 'message' => 'Step result recorded successfully.' . CandidatePool::message($data['pool'] ?? null)]);
	}

	/**
	 * PUT /candidates/{kode}/screening-notes {catatan_screening} — the recruiter edits the screening notes (internal) on the screening
	 * step (UAT 2026-12-02). They come from Prescreen and lock at the Confirm (the Shortlist reads the review's copy); a CV sent back
	 * by the manager opens them again. 409 when screening is decided, waiting in the Shortlist / for the users, or the candidate left
	 * the process. Answers with the process, as GET /process.
	 */
	public function screeningNotes(Request $request, TrnCandidateModel $candidate)
	{
		$data = $request->validate(['catatan_screening' => ['present', 'nullable', 'string', 'max:10000']]);
		if (!ScreeningReview::notesEditable($candidate)) {
			return $this->jsonFalse('The screening notes can no longer be edited: screening is confirmed or decided.', 409);
		}
		$candidate->appliedCandidate?->update(['catatan_screening' => trim((string) $data['catatan_screening']) ?: null, 'updated_by' => $this->nik($request)]);

		return $this->jsonTrue(['data' => $this->process($candidate->refresh()), 'message' => 'Screening notes saved.']);
	}

	private function process(TrnCandidateModel $candidate): array
	{
		return [
			'status_rekrutmen' => $candidate->status_rekrutmen,
			// the working screening notes (Prescreen → screening step, internal) and whether the step page may still edit them
			'catatan_screening' => $candidate->appliedCandidate?->catatan_screening,
			'catatan_screening_editable' => ScreeningReview::notesEditable($candidate),
			'tahap' => $candidate->tahap,
			'current_steps' => $candidate->currentSteps(),
			'stages' => $candidate->stages(),
			// the latest approval of screening by the PTK's users (null before HR's first Pass); the internal notes only for the
			// recruiter who confirmed it and the recruitment manager
			'screening_review' => ScreeningReview::present($review = ScreeningReview::latest($candidate), ScreeningReview::mayReadNotes($review, request())),
			// the recruitment cost items of this candidate's steps, with their amounts
			'costs' => CandidateCosts::forCandidate($candidate),
		];
	}
}
