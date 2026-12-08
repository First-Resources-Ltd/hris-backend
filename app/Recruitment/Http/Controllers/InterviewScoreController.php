<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Http\Requests\InterviewScoreRequest;
use App\Recruitment\Models\TrnInterviewModel;
use App\Recruitment\Models\TrnInterviewScoreModel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Scores of a session (trn_interview_score): one row per interviewer per criterion they picked.
 * Routes use scoped binding, so a score of another interview answers 404.
 */
class InterviewScoreController extends BaseController
{
	/** GET /interviews/{id}/scores?nik= */
	public function index(Request $request, TrnInterviewModel $interview)
	{
		$rows = $interview->scores()
			->with('kriteria')
			->when($request->query('nik'), fn($q, $nik) => $q->where('nik', $nik))
			->orderBy('nik')
			->orderBy('id')
			->get();

		return $this->jsonTrue(['data' => $rows]);
	}

	/** GET /interviews/{id}/scores/{score} */
	public function show(TrnInterviewModel $interview, TrnInterviewScoreModel $score)
	{
		return $this->jsonTrue(['data' => $score->load('kriteria')]);
	}

	/**
	 * POST /interviews/{id}/scores {nik, kode_kriteria, skor?, catatan?} — picking a criterion is allowed any time;
	 * skor and catatan while the interview is scheduled or done (the form opens once the invitation went out). Saving a score
	 * may confirm the candidate.
	 */
	public function store(InterviewScoreRequest $request, TrnInterviewModel $interview)
	{
		$data = $request->validated();
		if ($this->fillsReport($data) && !$interview->acceptsForm()) return $this->notDoneYet();

		$nik = $this->nik($request);
		$score = DB::transaction(function () use ($interview, $data, $nik) {
			$score = $interview->scores()->create([...$data, 'created_by' => $nik, 'updated_by' => $nik]);
			$interview->confirmCandidateIfUserApproved($nik);
			return $score;
		});

		return $this->jsonTrue(['data' => $score->refresh()->load('kriteria'), 'message' => 'Interview score created successfully.']);
	}

	/** PUT/PATCH /interviews/{id}/scores/{score} {skor?, catatan?} — while the interview is scheduled or done (clearing is allowed). */
	public function update(InterviewScoreRequest $request, TrnInterviewModel $interview, TrnInterviewScoreModel $score)
	{
		$data = $request->validated();
		// a user form submitted through the link is final
		if ($interview->interviewers()->where('nik', $score->nik)->whereNotNull('form_submitted_at')->exists()) {
			return $this->jsonFalse('This interview form was submitted by the user: it is final.', 409);
		}
		if ($this->fillsReport($data) && !$interview->acceptsForm()) return $this->notDoneYet();

		$nik = $this->nik($request);
		DB::transaction(function () use ($interview, $score, $data, $nik) {
			$score->update([...$data, 'updated_by' => $nik]);
			$interview->confirmCandidateIfUserApproved($nik);
		});

		return $this->jsonTrue(['data' => $score->refresh()->load('kriteria'), 'message' => 'Interview score updated successfully.']);
	}

	/** skor and catatan are the interview report, written after the session. */
	private function fillsReport(array $data): bool
	{
		return isset($data['skor']) || filled($data['catatan'] ?? null);
	}

	private function notDoneYet()
	{
		return $this->jsonFalse('Scores and notes can only be filled in while the interview is scheduled or done.', 409);
	}

	/** DELETE /interviews/{id}/scores/{score} — the interviewer un-picks the criterion. */
	public function destroy(TrnInterviewModel $interview, TrnInterviewScoreModel $score)
	{
		return $this->deleteOrConflict($score, 'Interview score');
	}
}
