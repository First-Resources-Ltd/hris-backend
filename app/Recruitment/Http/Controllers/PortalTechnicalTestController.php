<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Enums\CandidateAction;
use App\Recruitment\Support\CandidateFiles;
use App\Recruitment\Enums\RecruitmentStep;
use App\Recruitment\Enums\TechnicalTestStatus;
use App\Recruitment\Http\Requests\TechnicalTestAnswerRequest;
use App\Recruitment\Models\TrnCandidateModel;
use App\Recruitment\Models\TrnTechnicalTestModel;
use App\Recruitment\Support\CandidateHistory;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Portal 2 (/portal/technical-tests): the candidate reads their tests and uploads a .zip answer.
 * These routes ignore the profile form's submit lock. The assessor's score and notes are never shown.
 */
class PortalTechnicalTestController extends BaseController
{
	/** Test fields the candidate sees. */
	private const VISIBLE = ['id', 'deskripsi', 'deadline', 'status', 'submitted_at', 'has_brief', 'has_jawaban'];

	/** The candidate's own test; another candidate's answers 404. */
	private function find(TrnCandidateModel $candidate, int $id): TrnTechnicalTestModel
	{
		return $candidate->technicalTests()->findOrFail($id);
	}

	/** GET /portal/technical-tests — newest first. */
	public function index(TrnCandidateModel $candidate)
	{
		$tests = $candidate->technicalTests()->orderByDesc('id')->get()
			->map(fn($test) => Arr::only($test->toArray(), self::VISIBLE));

		return $this->jsonTrue(['data' => $tests]);
	}

	/** GET /portal/technical-tests/{id}/brief */
	public function brief(TrnCandidateModel $candidate, int $id)
	{
		$brief = $this->find($candidate, $id)->brief_url;

		return $this->downloadFrom(CandidateFiles::diskOf($brief, TrnTechnicalTestModel::DISK), $brief, 'Brief not found.');
	}

	/**
	 * POST /portal/technical-tests/{id}/answer (multipart, jawaban: .zip) — while the test is open and
	 * before the deadline. A new upload replaces the earlier one.
	 */
	public function answer(TechnicalTestAnswerRequest $request, TrnCandidateModel $candidate, int $id)
	{
		$test = $this->find($candidate, $id);
		if (!$candidate->isInProcess()) {
			return $this->jsonFalse('This test can no longer be answered.', 409);
		}
		if (!$test->status->isOpen()) {
			return $this->jsonFalse("This test is {$test->status->value} and can no longer be answered.", 409);
		}
		if ($test->isPastDeadline()) {
			return $this->jsonFalse('The deadline for this test has passed.', 409);
		}

		$oldAnswer = $test->jawaban_url;
		$path = CandidateFiles::store($request->file('jawaban'), CandidateFiles::JAWABAN_TES, $candidate->kode);

		try {
			DB::transaction(function () use ($test, $candidate, $path) {
				$test->update([
					'jawaban_url' => $path,
					'submitted_at' => now(resolve('app_timezone')),
					'status' => TechnicalTestStatus::Submitted,
				]);
				CandidateHistory::log($candidate, CandidateAction::TechnicalTestAnswered, RecruitmentStep::TechnicalTest, ['reference' => $test->id]);
			});
		} catch (\Throwable $e) {
			CandidateFiles::delete($path, TrnTechnicalTestModel::DISK);
			throw $e;
		}
		if ($oldAnswer) CandidateFiles::delete($oldAnswer, TrnTechnicalTestModel::DISK);

		return $this->jsonTrue([
			'data' => Arr::only($test->refresh()->toArray(), self::VISIBLE),
			'message' => 'Your answer has been uploaded.',
		]);
	}
}
