<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Enums\OnboardingStatus;
use App\Recruitment\Http\Requests\McuJoinDateRequest;
use App\Recruitment\Enums\CandidateAction;
use App\Recruitment\Support\CandidateFiles;
use App\Recruitment\Enums\McuResult;
use App\Recruitment\Enums\RecruitmentStep;
use App\Recruitment\Http\Requests\McuRequest;
use App\Recruitment\Http\Requests\McuResultRequest;
use App\Recruitment\Models\TrnCandidateModel;
use App\Recruitment\Models\TrnMcuModel;
use App\Recruitment\Support\CandidateHistory;
use App\Recruitment\Support\McuLetter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Medical check-ups for HR (trn_mcu). One scheduled MCU per candidate at a time; any HR user records the clinic's
 * result. A result correction or a second opinion may bring a failed candidate back in process
 * (TrnCandidateModel::cannotReopenFor()); the candidate sees the schedule through Portal 2 (PortalMcuController).
 */
class McuController extends BaseController
{
	/** GET /candidates/{kode}/mcus — every MCU, newest first. */
	public function index(TrnCandidateModel $candidate)
	{
		return $this->jsonTrue(['data' => $candidate->mcus()->orderByDesc('id')->get()]);
	}

	/** GET /mcus/{id} */
	public function show(TrnMcuModel $mcu)
	{
		return $this->jsonTrue(['data' => $mcu->load('candidate')]);
	}

	/**
	 * POST /candidates/{kode}/mcus {tanggal, kode_lab, alamat?}
	 * The MCU must be on the candidate's step list, the candidate in process, and no MCU still scheduled.
	 */
	public function store(McuRequest $request, TrnCandidateModel $candidate)
	{
		if (!$candidate->hasStep(RecruitmentStep::Mcu)) {
			return $this->jsonFalse("The MCU is not in this candidate's process.", 409);
		}
		if (!$candidate->isInProcess()) {
			return $this->jsonFalse("A candidate who is {$candidate->status_rekrutmen->value} cannot get an MCU.", 409);
		}
		if ($response = $this->stepNotOpen($candidate, RecruitmentStep::Mcu)) return $response;
		if ($candidate->latestMcu()?->hasil === McuResult::Scheduled) {
			return $this->jsonFalse('This candidate already has a scheduled MCU. Cancel it or record its result first.', 409);
		}

		$nik = $this->nik($request);
		$mcu = DB::transaction(function () use ($request, $candidate, $nik) {
			$mcu = $candidate->mcus()->create([
				...$request->validated(),
				'hasil' => McuResult::Scheduled,
				'created_by' => $nik,
				'updated_by' => $nik,
			]);
			CandidateHistory::log($candidate, CandidateAction::McuScheduled, RecruitmentStep::Mcu, ['reference' => $mcu->id, 'note' => 'On ' . $request->validated('tanggal')]);

			return $mcu;
		});

		return $this->jsonTrue(['data' => $mcu->refresh()->load('lab'), 'message' => 'MCU scheduled successfully.']);
	}

	/** PATCH /mcus/{id} {tanggal?, kode_lab?, alamat?} — only while scheduled. */
	public function update(McuRequest $request, TrnMcuModel $mcu)
	{
		if ($mcu->hasil !== McuResult::Scheduled) {
			return $this->jsonFalse("An MCU with result {$mcu->hasil->value} can no longer change. Correct its result instead.", 409);
		}

		DB::transaction(function () use ($request, $mcu) {
			$mcu->update([...$request->validated(), 'updated_by' => $this->nik($request)]);
			// a new date, lab or address is a reschedule (the candidate is emailed the new details)
			if ($mcu->wasChanged(['tanggal', 'kode_lab', 'alamat'])) {
				CandidateHistory::log($mcu->candidate, CandidateAction::McuRescheduled, RecruitmentStep::Mcu, ['reference' => $mcu->id, 'note' => 'On ' . $request->validated('tanggal', $mcu->tanggal)]);
			}
		});

		return $this->jsonTrue(['data' => $mcu->refresh(), 'message' => 'MCU updated successfully.']);
	}

	/** POST /mcus/{id}/cancel — only while scheduled. A cancelled MCU is skipped when reading the step. */
	public function cancel(Request $request, TrnMcuModel $mcu)
	{
		if ($mcu->hasil !== McuResult::Scheduled) {
			return $this->jsonFalse("An MCU with result {$mcu->hasil->value} cannot be cancelled.", 409);
		}

		$nik = $this->nik($request);
		DB::transaction(function () use ($mcu, $nik) {
			$mcu->update(['hasil' => McuResult::Cancelled, 'updated_by' => $nik]);
			CandidateHistory::log($mcu->candidate, CandidateAction::McuCancelled, RecruitmentStep::Mcu, ['reference' => $mcu->id]);
			$mcu->candidate->recalculateRecruitmentStatus($nik);
		});

		return $this->jsonTrue(['data' => $mcu->refresh(), 'message' => 'MCU cancelled successfully.']);
	}

	/**
	 * POST /mcus/{id}/result (multipart) {hasil: fit|fit_with_note|unfit, catatan?, report?}
	 * Records the clinic's result on a scheduled MCU of a candidate in process, at any time. Unfit fails the candidate.
	 */
	public function record(McuResultRequest $request, TrnMcuModel $mcu)
	{
		if ($mcu->hasil !== McuResult::Scheduled) {
			return $this->jsonFalse("An MCU with result {$mcu->hasil->value} cannot get a result. Correct it instead.", 409);
		}
		if (!$mcu->candidate->isInProcess()) {
			return $this->jsonFalse("A candidate who is {$mcu->candidate->status_rekrutmen->value} can no longer get an MCU result.", 409);
		}

		return $this->saveResult($request, $mcu, 'MCU result recorded successfully.');
	}

	/**
	 * PATCH /mcus/{id}/result (multipart; send as POST with _method=PATCH when uploading a report)
	 * {hasil, catatan?, report?} — corrects the result of the candidate's latest MCU, while HR has not passed or
	 * failed the MCU step.
	 */
	public function correct(McuResultRequest $request, TrnMcuModel $mcu)
	{
		if (!$mcu->hasil->isRecorded()) {
			return $this->jsonFalse("An MCU with result {$mcu->hasil->value} has no result to correct.", 409);
		}
		if ($reason = $this->cannotChangeOutcome($mcu)) return $this->jsonFalse($reason, 409);

		return $this->saveResult($request, $mcu, 'MCU result corrected successfully.');
	}

	/**
	 * POST /mcus/{id}/second-opinion {tanggal, kode_lab, alamat?} — schedules a new MCU reviewing this unfit one,
	 * which must be the candidate's latest. The candidate goes back in process until the new result is in.
	 */
	public function secondOpinion(McuRequest $request, TrnMcuModel $mcu)
	{
		if ($mcu->hasil !== McuResult::Unfit) {
			return $this->jsonFalse('A second opinion can only be asked for an unfit MCU.', 409);
		}
		if ($reason = $this->cannotChangeOutcome($mcu)) return $this->jsonFalse($reason, 409);

		$nik = $this->nik($request);
		$candidate = $mcu->candidate;
		$secondOpinion = DB::transaction(function () use ($request, $mcu, $candidate, $nik) {
			$candidate->reopen($nik);
			$secondOpinion = $candidate->mcus()->create([
				...$request->validated(),
				'id_mcu_sebelumnya' => $mcu->id,
				'hasil' => McuResult::Scheduled,
				'created_by' => $nik,
				'updated_by' => $nik,
			]);
			CandidateHistory::log($candidate, CandidateAction::McuSecondOpinion, RecruitmentStep::Mcu, ['reference' => $secondOpinion->id, 'note' => "Second opinion on MCU #{$mcu->id}"]);
			$candidate->recalculateRecruitmentStatus($nik);

			return $secondOpinion;
		});

		return $this->jsonTrue([
			'data' => $secondOpinion->refresh()->load(['lab', 'candidate']),
			'message' => 'Second opinion MCU scheduled successfully.',
		]);
	}

	/**
	 * POST /mcus/{id}/letter — generates the MCU cover letter as a PDF (inline), dated today (McuLetter). The first letter of
	 * the candidate makes their number (trn_candidate.nomor_mcu, timeline mcu_letter_issued); later letters, for this or
	 * another MCU, keep it. Not for a cancelled MCU, and the first letter only for a candidate in process.
	 * The company is the candidate's, picked by payroll on the C&B proposal (offering); the MCU only reads it.
	 * 422 {missing: {field: message}} when the data the letter needs is incomplete.
	 */
	public function letter(Request $request, TrnMcuModel $mcu)
	{
		if ($mcu->hasil === McuResult::Cancelled) {
			return $this->jsonFalse('A cancelled MCU cannot get a letter.', 409);
		}
		$candidate = $mcu->candidate;
		if ($candidate->nomor_mcu === null && !$candidate->isInProcess()) {
			return $this->jsonFalse("A candidate who is {$candidate->status_rekrutmen->value} cannot get an MCU letter.", 409);
		}
		if ($missing = McuLetter::missing($mcu)) {
			return response()->json([
				'success' => false,
				'message' => 'The MCU letter cannot be made yet: ' . implode(' ', $missing),
				'data' => ['missing' => $missing],
			], 422);
		}

		if ($candidate->nomor_mcu === null) {
			$nik = $this->nik($request);
			DB::transaction(function () use ($mcu, $candidate, $nik) {
				$locked = TrnCandidateModel::whereKey($candidate->kode)->lockForUpdate()->firstOrFail();
				if ($locked->nomor_mcu !== null) return;
				$locked->update(['nomor_mcu' => McuLetter::nextNomor(now(resolve('app_timezone'))), 'updated_by' => $nik]);
				CandidateHistory::log($locked, CandidateAction::McuLetterIssued, RecruitmentStep::Mcu, ['reference' => $mcu->id, 'note' => $locked->nomor_mcu]);
			});
			$mcu->unsetRelation('candidate');
		}

		return McuLetter::response($mcu);
	}

	/** GET /mcus/{id}/report — the clinic's PDF. */
	public function report(TrnMcuModel $mcu)
	{
		return $this->downloadFrom(CandidateFiles::diskOf($mcu->report_url, TrnMcuModel::DISK), $mcu->report_url, 'Report not found.');
	}

	/** Why the outcome of this recorded MCU cannot change (correction, second opinion), or null when it can. */
	private function cannotChangeOutcome(TrnMcuModel $mcu): ?string
	{
		$candidate = $mcu->candidate;
		if ($candidate->latestMcu()?->id !== $mcu->id) return "Only the candidate's latest MCU can be changed.";
		// HR passes or fails the MCU step; after that its MCUs stay as they are
		if ($candidate->steps()->where('tahapan', RecruitmentStep::Mcu->value)->whereNotNull('hasil')->exists()) return 'The MCU step has already been decided.';

		return $candidate->cannotReopenFor(RecruitmentStep::Mcu);
	}

	/**
	 * Saves a recorded or corrected result in one transaction: a failed candidate is put back in process first,
	 * then the summary is recalculated from the new result. A new report replaces the old file.
	 */
	private function saveResult(McuResultRequest $request, TrnMcuModel $mcu, string $message)
	{
		$nik = $this->nik($request);
		$data = $request->validated();
		$candidate = $mcu->candidate;
		$oldReport = $mcu->report_url;
		$report = $request->hasFile('report') ? TrnMcuModel::storeReport($request->file('report'), $candidate->kode) : null;
		$firstResult = $mcu->hasil === McuResult::Scheduled;

		try {
			DB::transaction(function () use ($mcu, $candidate, $data, $report, $oldReport, $nik, $firstResult) {
				$candidate->reopen($nik);
				$mcu->update([
					'hasil' => $data['hasil'],
					'catatan' => $data['catatan'] ?? null,
					'report_url' => $report ?? $oldReport,
					'recorded_at' => now(resolve('app_timezone')),
					'updated_by' => $nik,
				]);
				CandidateHistory::log($candidate, $firstResult ? CandidateAction::McuResultRecorded : CandidateAction::McuResultCorrected, RecruitmentStep::Mcu, [
					'reference' => $mcu->id, 'note' => ucfirst(str_replace('_', ' ', $data['hasil'])),
				]);
				$candidate->recalculateRecruitmentStatus($nik);
			});
		} catch (\Throwable $e) {
			if ($report) CandidateFiles::delete($report, TrnMcuModel::DISK);
			throw $e;
		}
		if ($report && $oldReport) CandidateFiles::delete($oldReport, TrnMcuModel::DISK);

		return $this->jsonTrue(['data' => $mcu->refresh()->load('candidate'), 'message' => $message]);
	}

	/**
	 * PATCH /candidates/{kode}/join-date {tanggal_bergabung|null} — the join date changes at the MCU step. Kept in
	 * tanggal_bergabung_mcu: the C&B proposal and the offer letter keep the join date picked before the C&B proposal, and the
	 * onboarding starts from this one. null goes back to the offer's. While the MCU step is open and before an onboarding is
	 * opened (from then on the onboarding page changes it); 409 otherwise.
	 */
	public function joinDate(McuJoinDateRequest $request, TrnCandidateModel $candidate)
	{
		if (!$candidate->hasStep(RecruitmentStep::Mcu)) {
			return $this->jsonFalse("The MCU is not in this candidate's process.", 409);
		}
		if (!$candidate->isInProcess()) {
			return $this->jsonFalse("A candidate who is {$candidate->status_rekrutmen->value} cannot change the join date.", 409);
		}
		if ($response = $this->stepNotOpen($candidate, RecruitmentStep::Mcu)) return $response;
		if ($candidate->onboardings()->whereIn('status', [OnboardingStatus::Draft->value, OnboardingStatus::Posted->value])->exists()) {
			return $this->jsonFalse('The onboarding is already open: change the join date on the onboarding page.', 409);
		}

		$date = $request->validated('tanggal_bergabung');
		$before = $candidate->tanggal_bergabung_mcu?->toDateString() ?? $candidate->tanggal_bergabung?->toDateString();
		DB::transaction(function () use ($candidate, $date, $before, $request) {
			$candidate->update(['tanggal_bergabung_mcu' => $date, 'updated_by' => $this->nik($request)]);
			$after = $date ?? $candidate->tanggal_bergabung?->toDateString();
			CandidateHistory::log($candidate, CandidateAction::JoinDateChanged, RecruitmentStep::Mcu, [
				'to' => null, 'note' => 'Join date ' . ($before ?? '-') . ' → ' . ($after ?? '-'), 'quiet' => true,
			]);
		});

		return $this->jsonTrue(['data' => $candidate->refresh(), 'message' => 'Join date updated.']);
	}
}
