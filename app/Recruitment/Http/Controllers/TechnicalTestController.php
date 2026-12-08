<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Enums\CandidateAction;
use App\Recruitment\Support\CandidateFiles;
use App\Recruitment\Enums\RecruitmentStep;
use App\Recruitment\Enums\TechnicalTestStatus;
use App\Recruitment\Http\Requests\AssessTechnicalTestRequest;
use App\Recruitment\Http\Requests\TechnicalTestRequest;
use App\Recruitment\Models\TrnCandidateModel;
use App\Recruitment\Models\TrnTechnicalTestModel;
use App\Recruitment\Support\CandidateHistory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Technical tests for HR and the assessor (trn_technical_test). One open test (assigned or submitted) per candidate
 * at a time; the candidate answers through Portal 2 (PortalTechnicalTestController).
 */
class TechnicalTestController extends BaseController
{
	/** GET /candidates/{kode}/technical-tests — every test, newest first. */
	public function index(TrnCandidateModel $candidate)
	{
		return $this->jsonTrue(['data' => $candidate->technicalTests()->orderByDesc('id')->get()]);
	}

	/** GET /technical-tests/{id} */
	public function show(TrnTechnicalTestModel $technicalTest)
	{
		return $this->jsonTrue(['data' => $technicalTest->load('candidate')]);
	}

	/**
	 * POST /candidates/{kode}/technical-tests (multipart) {deskripsi, deadline, nik_assessor, brief?}
	 * The technical test must be on the candidate's step list, the candidate in process, and no test still open.
	 */
	public function store(TechnicalTestRequest $request, TrnCandidateModel $candidate)
	{
		if (!$candidate->hasStep(RecruitmentStep::TechnicalTest)) {
			return $this->jsonFalse("The technical test is not in this candidate's process.", 409);
		}
		if (!$candidate->isInProcess()) {
			return $this->jsonFalse("A candidate who is {$candidate->status_rekrutmen->value} cannot get a technical test.", 409);
		}
		if ($response = $this->stepNotOpen($candidate, RecruitmentStep::TechnicalTest)) return $response;
		if ($candidate->technicalTests()->orderByDesc('id')->first()?->status->isOpen()) {
			return $this->jsonFalse('This candidate already has an open technical test. Cancel or assess it first.', 409);
		}

		$nik = $this->nik($request);
		$data = $request->safe()->except('brief');
		$brief = $request->hasFile('brief') ? TrnTechnicalTestModel::storeFile($request->file('brief'), CandidateFiles::BRIEF_TES, $candidate->kode) : null;

		try {
			$test = DB::transaction(function () use ($candidate, $data, $brief, $nik) {
				$test = $candidate->technicalTests()->create([
					...$data,
					'brief_url' => $brief,
					'status' => TechnicalTestStatus::Assigned,
					'created_by' => $nik,
					'updated_by' => $nik,
				]);
				CandidateHistory::log($candidate, CandidateAction::TechnicalTestAssigned, RecruitmentStep::TechnicalTest, ['reference' => $test->id, 'note' => "Deadline {$data['deadline']}"]);

				return $test;
			});
		} catch (\Throwable $e) {
			if ($brief) CandidateFiles::delete($brief, TrnTechnicalTestModel::DISK);
			throw $e;
		}

		return $this->jsonTrue(['data' => $test->refresh(), 'message' => 'Technical test assigned successfully.']);
	}

	/**
	 * PATCH /technical-tests/{id} (multipart; send as POST with _method=PATCH when uploading a brief)
	 * {deskripsi?, deadline?, nik_assessor?, brief?} — only while open. A new brief replaces the old file.
	 */
	public function update(TechnicalTestRequest $request, TrnTechnicalTestModel $technicalTest)
	{
		if (!$technicalTest->status->isOpen()) {
			return $this->jsonFalse("A technical test with status {$technicalTest->status->value} can no longer change.", 409);
		}

		$data = $request->safe()->except('brief');
		$oldBrief = $technicalTest->brief_url;
		if ($request->hasFile('brief')) {
			$data['brief_url'] = TrnTechnicalTestModel::storeFile($request->file('brief'), CandidateFiles::BRIEF_TES, $technicalTest->kode_candidate);
		}

		$technicalTest->update([...$data, 'updated_by' => $this->nik($request)]);
		if (isset($data['brief_url']) && $oldBrief) CandidateFiles::delete($oldBrief, TrnTechnicalTestModel::DISK);

		return $this->jsonTrue(['data' => $technicalTest->refresh(), 'message' => 'Technical test updated successfully.']);
	}

	/** POST /technical-tests/{id}/cancel — only while open. A cancelled test counts as not started. */
	public function cancel(Request $request, TrnTechnicalTestModel $technicalTest)
	{
		if (!$technicalTest->status->isOpen()) {
			return $this->jsonFalse("A technical test with status {$technicalTest->status->value} cannot be cancelled.", 409);
		}

		$nik = $this->nik($request);
		DB::transaction(function () use ($technicalTest, $nik) {
			$technicalTest->update(['status' => TechnicalTestStatus::Cancelled, 'updated_by' => $nik]);
			CandidateHistory::log($technicalTest->candidate, CandidateAction::TechnicalTestCancelled, RecruitmentStep::TechnicalTest, ['reference' => $technicalTest->id]);
			$technicalTest->candidate->recalculateRecruitmentStatus($nik);
		});

		return $this->jsonTrue(['data' => $technicalTest->refresh(), 'message' => 'Technical test cancelled successfully.']);
	}

	/**
	 * POST /technical-tests/{id}/assess {skor, hasil: passed|failed, catatan?} — only the named assessor.
	 * Allowed on a submitted test, or on a test never submitted once the deadline has passed (then only as failed).
	 * A failed test fails the candidate; passing may complete them.
	 */
	public function assess(AssessTechnicalTestRequest $request, TrnTechnicalTestModel $technicalTest)
	{
		$nik = $this->nik($request);
		if ($nik !== $technicalTest->nik_assessor) {
			return $this->jsonFalse('Only the assessor of this technical test can assess it.', 403);
		}

		$data = $request->validated();
		$hasil = TechnicalTestStatus::from($data['hasil']);
		$candidate = $technicalTest->candidate;

		if (!$candidate->isInProcess()) {
			return $this->jsonFalse("A candidate who is {$candidate->status_rekrutmen->value} can no longer be assessed.", 409);
		}
		if ($technicalTest->status === TechnicalTestStatus::Assigned) {
			if (!$technicalTest->isPastDeadline()) {
				return $this->jsonFalse('The candidate has not submitted an answer yet and the deadline has not passed.', 409);
			}
			if ($hasil !== TechnicalTestStatus::Failed) {
				return $this->jsonFalse('A test that was never submitted can only be assessed as failed.', 409);
			}
		} elseif ($technicalTest->status !== TechnicalTestStatus::Submitted) {
			return $this->jsonFalse("A technical test with status {$technicalTest->status->value} cannot be assessed.", 409);
		}

		DB::transaction(function () use ($technicalTest, $candidate, $data, $hasil, $nik) {
			$technicalTest->update([
				'status' => $hasil,
				'skor' => $data['skor'] ?? null,
				'catatan' => $data['catatan'] ?? null,
				'assessed_at' => now(resolve('app_timezone')),
				'updated_by' => $nik,
			]);
			CandidateHistory::log($candidate, CandidateAction::TechnicalTestAssessed, RecruitmentStep::TechnicalTest, [
				'reference' => $technicalTest->id,
				'note' => ucfirst($hasil->value) . (isset($data['skor']) ? ", score {$data['skor']}" : ''),
			]);
			$candidate->recalculateRecruitmentStatus($nik);
		});

		return $this->jsonTrue([
			'data' => $technicalTest->refresh()->load('candidate'),
			'message' => 'Technical test assessed successfully.',
		]);
	}

	/** GET /technical-tests/{id}/brief */
	public function brief(TrnTechnicalTestModel $technicalTest)
	{
		return $this->downloadFrom(CandidateFiles::diskOf($technicalTest->brief_url, TrnTechnicalTestModel::DISK), $technicalTest->brief_url, 'Brief not found.');
	}

	/** GET /technical-tests/{id}/answer — the candidate's .zip. */
	public function answer(TrnTechnicalTestModel $technicalTest)
	{
		return $this->downloadFrom(CandidateFiles::diskOf($technicalTest->jawaban_url, TrnTechnicalTestModel::DISK), $technicalTest->jawaban_url, 'Answer not found.');
	}
}
