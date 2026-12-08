<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Http\Requests\InterviewerRequest;
use App\Recruitment\Enums\InterviewerRole;
use App\Recruitment\Support\InterviewerEmails;
use Illuminate\Support\Arr;
use App\Recruitment\Models\TrnInterviewInterviewerModel;
use App\Recruitment\Models\TrnInterviewModel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Interviewers of a session (trn_interview_interviewer), addressed by NIK. Each keeps their own scale. */
class InterviewInterviewerController extends BaseController
{
	private function find(TrnInterviewModel $interview, string $nik): TrnInterviewInterviewerModel
	{
		return TrnInterviewInterviewerModel::where('kode_interview', $interview->id)->where('nik', $nik)->firstOrFail();
	}

	/** GET /interviews/{id}/interviewers */
	public function index(TrnInterviewModel $interview)
	{
		return $this->jsonTrue(['data' => $interview->interviewers()->orderBy('peran')->get()]);
	}

	/** GET /interviews/{id}/interviewers/{nik} */
	public function show(TrnInterviewModel $interview, string $nik)
	{
		return $this->jsonTrue(['data' => $this->find($interview, $nik)]);
	}

	/**
	 * POST /interviews/{id}/interviewers {nik, peran, skor_max?, rekomendasi?}
	 * The interviewer gets the scale and rules of the interview template of the PTK, else of the PTK's recruiter, else the
	 * default. They fill the form of their side (its active criteria as empty scores, with their weights) only when nobody on
	 * that side does yet; otherwise they are only invited. A user is emailed the invitation. Returned with their scores.
	 * 409 for a user once the user report is approved (the session is over).
	 */
	public function store(InterviewerRequest $request, TrnInterviewModel $interview)
	{
		$data = $request->validated();
		if ($this->writesReport($data) && !$interview->acceptsForm()) return $this->notDoneYet();

		$nik = $this->nik($request);
		$role = InterviewerRole::from($data['peran']);
		// the approved user report closes the session: nobody else is invited after it (UAT 38)
		if ($role === InterviewerRole::User && $interview->userReportApproved()) {
			return $this->jsonFalse('The user interview report is already approved, so the interview is over: no user can be added.', 409);
		}

		$interviewer = DB::transaction(function () use ($data, $interview, $role, $nik) {
			// the user report's filler is picked with form-roles (UAT 2026-11-30); the HR side's first interviewer fills HR's form
			$fillsForm = $role !== InterviewerRole::User && !$interview->interviewers()->where('peran', $role->value)->where('pengisi_form', true)->exists();
			$interviewer = $interview->addInterviewer($data['nik'], $role, $fillsForm, $nik);
			$extra = Arr::except($data, ['nik', 'peran']);
			if ($extra) $interviewer->update([...$extra, 'updated_by' => $nik]);
			if ($role === InterviewerRole::User) InterviewerEmails::queue($interview->id, [$interviewer->nik], InterviewerEmails::INVITED);

			return $interviewer;
		});

		return $this->jsonTrue([
			'data' => [
				...$interviewer->toArray(),
				'scores' => $interview->scores()->with('kriteria')->where('nik', $interviewer->nik)->orderBy('id')->get(),
			],
			'message' => 'Interviewer added successfully.',
		]);
	}

	/**
	 * PUT/PATCH /interviews/{id}/interviewers/{nik} {peran?, skor_max?, rekomendasi?, catatan_rekomendasi?}
	 * skor_max cannot drop below a score this interviewer already gave. A recommendation that differs from the one the
	 * interviewer's rules give for their average needs catatan_rekomendasi of at least min_karakter_catatan characters (422);
	 * otherwise the note is optional. A user-side "lanjut" on a finished interview confirms the candidate.
	 */
	public function update(InterviewerRequest $request, TrnInterviewModel $interview, string $nik)
	{
		$interviewer = $this->find($interview, $nik);
		$data = $request->validated();

		if ($this->writesReport($data) && !$interview->acceptsForm()) return $this->notDoneYet();

		if (isset($data['skor_max'])) {
			$highest = $interview->scores()->where('nik', $nik)->max('skor');
			if ($highest !== null && $highest > $data['skor_max']) {
				return $this->jsonFalse("skor_max cannot be lower than a score already given ($highest).", 409);
			}
		}

		if ($interviewer->form_submitted_at && array_intersect(array_keys($data), ['rekomendasi', 'catatan_rekomendasi', 'skor_max'])) {
			return $this->jsonFalse('The user has submitted this interview form: it is final.', 409);
		}

		if ($error = $this->recommendationNoteError($interviewer, $data)) {
			return $this->jsonFalse(['message' => $error, 'data' => ['catatan_rekomendasi' => [$error]]], 422);
		}

		$userNik = $this->nik($request);
		DB::transaction(function () use ($interview, $interviewer, $data, $userNik) {
			$interviewer->update([...$data, 'updated_by' => $userNik]);
			$interview->confirmCandidateIfUserApproved($userNik);
		});

		return $this->jsonTrue(['data' => $this->find($interview, $nik), 'message' => 'Interviewer updated successfully.']);
	}

	/** Why the note is missing or too short when the recommendation differs from the rules, else null. */
	private function recommendationNoteError(TrnInterviewInterviewerModel $interviewer, array $data): ?string
	{
		$recommendation = array_key_exists('rekomendasi', $data) ? $data['rekomendasi'] : $interviewer->rekomendasi?->value;
		$rule = $interviewer->ruleRecommendation();
		if ($recommendation === null || $rule === null || $recommendation === $rule->value) return null;

		$note = trim((string) (array_key_exists('catatan_rekomendasi', $data) ? $data['catatan_rekomendasi'] : $interviewer->catatan_rekomendasi));
		$min = max(1, (int) ($interviewer->aturan['min_karakter_catatan'] ?? 0));
		if (mb_strlen($note) >= $min) return null;

		return "The recommendation differs from the one for the average score ({$rule->value}): explain it in a note of at least $min characters.";
	}

	/** Whether the request writes any of the four report texts (an empty text clears one and is not a write). */
	private function writesReport(array $data): bool
	{
		foreach (TrnInterviewInterviewerModel::REPORT_FIELDS as $field) {
			if (filled($data[$field] ?? null)) return true;
		}

		return false;
	}

	private function notDoneYet()
	{
		return $this->jsonFalse('The written report can only be filled in while the interview is scheduled or done.', 409);
	}

	/** DELETE /interviews/{id}/interviewers/{nik} — the interviewer's scores are deleted with them (FK cascade). */
	public function destroy(TrnInterviewModel $interview, string $nik)
	{
		// the recruiter is the HR interviewer of every session and stays; so does a user whose form was submitted
		$interviewer = $this->find($interview, $nik);
		if ($interviewer->peran === InterviewerRole::Hr) {
			return $this->jsonFalse('The HR interviewer (the recruiter) cannot be removed from the interview.', 409);
		}
		if ($interviewer->form_submitted_at) {
			return $this->jsonFalse('This user already submitted the interview form and cannot be removed.', 409);
		}
		if ($interviewer->penyetuju) {
			return $this->jsonFalse('This user approves the user interview form: pick another reviewer in Edit first.', 409);
		}

		// composite key: delete through the query, Eloquent's delete() needs a single primary key
		TrnInterviewInterviewerModel::where('kode_interview', $interview->id)->where('nik', $nik)->delete();

		return $this->jsonTrue('Interviewer removed successfully.');
	}
}
