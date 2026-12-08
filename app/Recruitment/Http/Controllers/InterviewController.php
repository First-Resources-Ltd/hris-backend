<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Enums\CandidateAction;
use App\Recruitment\Enums\InterviewStatus;
use App\Recruitment\Enums\RecruitmentStep;
use App\Recruitment\Http\Requests\InterviewRequest;
use App\Recruitment\Http\Requests\RescheduleInterviewRequest;
use App\Recruitment\Models\TrnCandidateModel;
use App\Recruitment\Models\TrnInterviewInterviewerModel;
use App\Recruitment\Models\TrnInterviewModel;
use App\Recruitment\Support\CandidateHistory;
use App\Recruitment\Support\InterviewerEmails;
use App\Recruitment\Support\RecruiterScope;
use Illuminate\Support\Arr;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;

/** Interview sessions (trn_interview). A session can be joint (HR and user) or separate. */
class InterviewController extends BaseController
{
	/** GET /interviews?kode_candidate=&kode_talent_request=&status=&from=Y-m-d&to=Y-m-d&per_page= */
	public function index(Request $request, RecruiterScope $scope)
	{
		$query = TrnInterviewModel::query()
			->with('interviewers')
			// a recruiter sees the interviews of their own PTKs only
			->when(!$scope->seesAll($request, 'recruitment_process'), fn($q) => $q->whereIn('kode_talent_request', $scope->ownPtkCodes($request)))
			->when($request->query('kode_candidate'), fn($q, $kode) => $q->where('kode_candidate', $kode))
			->when($request->query('kode_talent_request'), fn($q, $kode) => $q->where('kode_talent_request', $kode))
			->when($request->query('status'), fn($q, $status) => $q->where('status', $status))
			->when($request->query('from'), fn($q, $from) => $q->whereDate('waktu_mulai', '>=', $from))
			->when($request->query('to'), fn($q, $to) => $q->whereDate('waktu_mulai', '<=', $to))
			->orderByDesc('waktu_mulai');

		return $this->jsonPaginated($query->paginate($this->perPage($request)));
	}

	/** GET /interviews/{id} — with interviewers, scores and the session it replaced. */
	public function show(TrnInterviewModel $interview)
	{
		return $this->jsonTrue(['data' => $interview->load(['interviewers', 'scores.kriteria', 'previous'])]);
	}

	/**
	 * Why the candidate cannot get a new or moved interview, or null when they can: the interview must be on their
	 * step list and they must still be in process.
	 */
	private function cannotSchedule(TrnCandidateModel $candidate): ?string
	{
		if (!$candidate->hasStep(RecruitmentStep::Interview)) return "The interview is not in this candidate's process.";
		if (!$candidate->isInProcess()) return "A candidate who is {$candidate->status_rekrutmen->value} cannot be scheduled for an interview.";

		return null;
	}

	/** The recruiter is the HR interviewer already: they cannot be invited as a user too. */
	private function recruiterInvited(?string $recruiter, array $data): ?string
	{
		return $recruiter && in_array($recruiter, $data['users'] ?? [], true)
			? 'The PTK\'s recruiter joins as the HR interviewer: do not invite them as a user.'
			: null;
	}

	/** The success message, naming the invited users without an office email (they get no invitation). */
	private function invitedMessage(string $message, array $niks): string
	{
		if (!$niks) return $message;
		$people = InterviewerEmails::people($niks);
		$missing = array_values(array_filter($niks, fn($nik) => !filter_var($people[$nik]->email_kantor ?? null, FILTER_VALIDATE_EMAIL)));
		$sent = count($niks) - count($missing);
		if ($sent) $message .= " The invitation is being emailed to $sent user(s).";
		if ($missing) $message .= ' No office email, so no invitation for: ' . implode(', ', array_map(fn($nik) => $people[$nik]->nama ?? $nik, $missing)) . '.';

		return $message;
	}

	/**
	 * POST /interviews — kode_talent_request defaults to the candidate's. See cannotSchedule() for who can be scheduled. The PTK's
	 * recruiter (else the scheduler) joins as the HR interviewer and fills the HR form; the users are invited, one of them
	 * (pengisi_form) fills the user form and another (penyetuju) approves or rejects it through a review link HR copies.
	 * The candidate and the users are emailed the invitation.
	 */
	public function store(InterviewRequest $request)
	{
		$data = $request->validated();
		$candidate = TrnCandidateModel::findOrFail($data['kode_candidate']);
		if ($reason = $this->cannotSchedule($candidate)) return $this->jsonFalse($reason, 409);
		// the stage of the interview must be open (every earlier step passed)
		if ($response = $this->stepNotOpen($candidate, RecruitmentStep::Interview)) return $response;

		$nik = $this->nik($request);
		$recruiter = (new TrnInterviewModel(['kode_talent_request' => $candidate->kode_talent_request]))->recruiterNik() ?: $nik;
		if ($error = $this->recruiterInvited($recruiter, $data)) return $this->jsonFalse(['message' => $error, 'data' => ['users' => [$error]]], 422);

		$interview = DB::transaction(function () use ($candidate, $data, $nik) {
			$interview = TrnInterviewModel::create([
				'kode_talent_request' => $candidate->kode_talent_request,
				...Arr::except($data, ['users', 'pengisi_form', 'penyetuju']),
				'status' => InterviewStatus::Scheduled,
				'created_by' => $nik,
				'updated_by' => $nik,
			]);
			$interview->ensureRecruiter($nik, $nik);
			$invited = $interview->syncUsers($data['users'], $data['pengisi_form'] ?? null, $data['penyetuju'] ?? null, $nik);
			InterviewerEmails::queue($interview->id, $invited, InterviewerEmails::INVITED);
			CandidateHistory::log($candidate, CandidateAction::InterviewScheduled, RecruitmentStep::Interview, ['reference' => $interview->id, 'note' => 'At ' . ($data['waktu_mulai'] ?? '')]);
			$candidate->refreshStage();

			return $interview;
		});

		return $this->jsonTrue([
			'data' => $interview->refresh()->load('interviewers'),
			'message' => $this->invitedMessage('Interview scheduled successfully.', $data['users']),
		]);
	}

	/**
	 * PUT/PATCH /interviews/{id} — only a scheduled session can be edited or closed (done, cancelled, no_show).
	 * Closing it as done may confirm the candidate if the user side already recommended "lanjut".
	 */
	public function update(InterviewRequest $request, TrnInterviewModel $interview)
	{
		if ($interview->status !== InterviewStatus::Scheduled) {
			return $this->jsonFalse("An interview with status {$interview->status->value} can no longer change.", 409);
		}

		$data = $request->validated();
		if (isset($data['status']) && !$interview->status->canMoveTo(InterviewStatus::from($data['status']))) {
			return $this->jsonFalse("Interview status cannot move to {$data['status']}.", 409);
		}

		if ($error = $this->recruiterInvited($interview->recruiterNik(), $data)) return $this->jsonFalse(['message' => $error, 'data' => ['users' => [$error]]], 422);
		// the report roles are set apart (form-roles, UAT 2026-11-30): users sent without them keep the current filler / approver
		if (isset($data['users'])) {
			$listed = array_map('strval', $data['users']);
			$keep = fn(?string $current) => $current !== null && in_array($current, $listed, true) ? $current : null;
			$filler = $interview->userFormFiller()?->nik;
			$approver = $interview->userFormReviewer()?->nik;
			if (!array_key_exists('pengisi_form', $data)) $data['pengisi_form'] = $keep($filler === null ? null : (string) $filler);
			if (!array_key_exists('penyetuju', $data)) $data['penyetuju'] = $keep($approver === null ? null : (string) $approver);
		}
		// a user form already submitted through the link is final: its filler stays
		$submitted = $interview->userFormFiller();
		if (isset($data['users']) && $submitted?->form_submitted_at
			&& (!in_array((string) $submitted->nik, array_map('strval', $data['users']), true) || (string) ($data['pengisi_form'] ?? '') !== (string) $submitted->nik)) {
			$error = 'The user form was already submitted: its user stays the form filler.';
			return $this->jsonFalse(['message' => $error, 'data' => ['pengisi_form' => [$error]]], 422);
		}
		// an approved user form keeps its reviewer
		$reviewer = $interview->userFormReviewer();
		if (isset($data['users']) && $reviewer && $interview->userFormApproved() && (string) ($data['penyetuju'] ?? '') !== (string) $reviewer->nik) {
			$error = 'The user form was already approved: its reviewer stays.';
			return $this->jsonFalse(['message' => $error, 'data' => ['penyetuju' => [$error]]], 422);
		}

		$nik = $this->nik($request);
		$invited = DB::transaction(function () use ($interview, $data, $nik) {
			$interview->update([...Arr::except($data, ['users', 'pengisi_form', 'penyetuju']), 'updated_by' => $nik]);
			$invited = [];
			if (isset($data['users'])) {
				$interview->ensureRecruiter($nik, $nik);
				$invited = $interview->syncUsers($data['users'], $data['pengisi_form'], $data['penyetuju'], $nik);
				InterviewerEmails::queue($interview->id, $invited, InterviewerEmails::INVITED);
				InterviewerEmails::queue($interview->id, $interview->newFormFillers, InterviewerEmails::FORM_LINK);
			}
			// closing the session is a step of the process; editing a scheduled one is not logged
			if (isset($data['status'])) {
				$closing = InterviewStatus::from($data['status']) === InterviewStatus::Done ? CandidateAction::InterviewDone : CandidateAction::InterviewCancelled;
				CandidateHistory::log($interview->candidate, $closing, RecruitmentStep::Interview, ['reference' => $interview->id, 'note' => $data['status'] === InterviewStatus::NoShow->value ? 'No show' : null]);
			}
			$interview->confirmCandidateIfUserApproved($nik);
			// closing or cancelling a session decides whether an interview still exists for the stage
			$interview->candidate->refresh()->refreshStage();

			return $invited;
		});

		return $this->jsonTrue([
			'data' => $interview->refresh()->load('interviewers'),
			'message' => $this->invitedMessage('Interview updated successfully.', $invited),
		]);
	}

	/**
	 * PUT /interviews/{id}/form-roles {pengisi_form, penyetuju} — who fills the user interview report and who approves it, set apart
	 * from the invitation (UAT 2026-11-30): two different invited users. A new filler gets the form link by email; the approver's
	 * link is copied by HR. 422 when a user is not invited, when the submitted report's filler would change, or when the approved
	 * report's approver would change; 409 unless the session is scheduled.
	 */
	public function formRoles(Request $request, TrnInterviewModel $interview)
	{
		if ($interview->status !== InterviewStatus::Scheduled) {
			return $this->jsonFalse("An interview with status {$interview->status->value} can no longer change.", 409);
		}
		$users = array_map('strval', $interview->userNiks());
		$data = $request->validate([
			'pengisi_form' => ['required', 'string', Rule::in($users)],
			'penyetuju' => ['required', 'string', Rule::in($users), 'different:pengisi_form'],
		], ['pengisi_form.in' => 'Pick one of the invited users.', 'penyetuju.in' => 'Pick one of the invited users.',
			'penyetuju.different' => 'The approver must be another user than the one who fills the report.']);

		$submitted = $interview->userFormFiller();
		if ($submitted?->form_submitted_at && (string) $data['pengisi_form'] !== (string) $submitted->nik) {
			return $this->jsonFalse(['message' => 'The user form was already submitted: its user stays the form filler.', 'data' => ['pengisi_form' => ['Already submitted.']]], 422);
		}
		$reviewer = $interview->userFormReviewer();
		if ($reviewer && $interview->userFormApproved() && (string) $data['penyetuju'] !== (string) $reviewer->nik) {
			return $this->jsonFalse(['message' => 'The user form was already approved: its reviewer stays.', 'data' => ['penyetuju' => ['Already approved.']]], 422);
		}

		$nik = $this->nik($request);
		DB::transaction(function () use ($interview, $users, $data, $nik) {
			$interview->syncUsers($users, $data['pengisi_form'], $data['penyetuju'], $nik);
			InterviewerEmails::queue($interview->id, $interview->newFormFillers, InterviewerEmails::FORM_LINK);
			$interview->update(['updated_by' => $nik]);
		});

		return $this->jsonTrue(['data' => $interview->refresh()->load('interviewers'), 'message' => 'Report filler and approver saved.']);
	}

	/** DELETE /interviews/{id} — an interview is never deleted (the user's call, 2026-10-28): reschedule it instead. */
	public function destroy(TrnInterviewModel $interview)
	{
		return $this->jsonFalse('An interview cannot be deleted. Reschedule it instead.', 409);
	}

	/**
	 * POST /interviews/{id}/reschedule — the old session is kept as "rescheduled" and a new scheduled session is
	 * created pointing back to it. Location, link and the interviewer list carry over unless new ones are sent;
	 * each interviewer keeps the criteria they had picked, without scores, notes or recommendations.
	 */
	public function reschedule(RescheduleInterviewRequest $request, TrnInterviewModel $interview)
	{
		if ($interview->status !== InterviewStatus::Scheduled) {
			return $this->jsonFalse("An interview with status {$interview->status->value} cannot be rescheduled.", 409);
		}
		if ($reason = $this->cannotSchedule($interview->candidate)) return $this->jsonFalse($reason, 409);

		$nik = $this->nik($request);
		$data = $request->validated();

		$newInterview = DB::transaction(function () use ($interview, $data, $nik) {
			$interview->update(['status' => InterviewStatus::Rescheduled, 'updated_by' => $nik]);

			$newInterview = TrnInterviewModel::create([
				'kode_talent_request' => $interview->kode_talent_request,
				'kode_candidate' => $interview->kode_candidate,
				'lokasi' => $interview->lokasi,
				'link' => $interview->link,
				'catatan_kandidat' => $interview->catatan_kandidat,
				...$data,
				'kode_interview_sebelumnya' => $interview->id,
				'status' => InterviewStatus::Scheduled,
				'created_by' => $nik,
				'updated_by' => $nik,
			]);

			foreach ($interview->interviewers as $interviewer) {
				$newInterview->interviewers()->create([
					'nik' => $interviewer->nik,
					'peran' => $interviewer->peran,
					'pengisi_form' => $interviewer->pengisi_form,
					'penyetuju' => $interviewer->penyetuju,
					'skor_min' => $interviewer->skor_min,
					'skor_max' => $interviewer->skor_max,
					'aturan' => $interviewer->aturan,
					'created_by' => $nik,
					'updated_by' => $nik,
				]);
				// the criteria picked in the old session carry over, with empty scores (not the template again)
				$picked = $interview->scores()->where('nik', $interviewer->nik)->orderBy('id')->pluck('bobot', 'kode_kriteria')->all();
				$newInterview->prefillScores($interviewer->nik, $picked, $nik);
			}
			// the old session's link stops working with it; the user form filler gets a new one in the reschedule email
			$newInterview->userFormFiller()?->issueFormToken($nik);
			$newInterview->userFormReviewer()?->issueReviewToken($nik);

			InterviewerEmails::queue($newInterview->id, $newInterview->userNiks(), InterviewerEmails::RESCHEDULED);
			CandidateHistory::log($interview->candidate, CandidateAction::InterviewRescheduled, RecruitmentStep::Interview, [
				'reference' => $newInterview->id, 'note' => "At {$newInterview->waktu_mulai}, instead of interview #{$interview->id}",
			]);
			$interview->candidate->refresh()->refreshStage();

			return $newInterview;
		});

		return $this->jsonTrue(['data' => $newInterview->load('interviewers'), 'message' => 'Interview rescheduled successfully.']);
	}

	/**
	 * POST /interviews/{id}/user-form/reopen — after the reviewer rejected the user form: the form filler can edit and submit it
	 * again through a new form link (the old one stops working); their scores stay filled. Returns the session; the filler's
	 * form_link is the link to copy. 409 unless the user form was rejected and the session still accepts forms.
	 */
	public function reopenUserForm(Request $request, TrnInterviewModel $interview)
	{
		$filler = $interview->userFormFiller();
		if (!$filler?->form_submitted_at || $filler->review_status !== TrnInterviewInterviewerModel::REVIEW_REJECTED) {
			return $this->jsonFalse('Only a user form its reviewer rejected can be reopened.', 409);
		}
		if (!$interview->acceptsForm()) return $this->jsonFalse('This interview no longer accepts the interview form.', 409);

		$nik = $this->nik($request);
		DB::transaction(function () use ($filler, $nik) {
			$filler->update(['form_submitted_at' => null, 'updated_by' => $nik]);
			$filler->issueFormToken($nik);
		});

		return $this->jsonTrue([
			'data' => $interview->refresh()->load('interviewers'),
			'message' => 'The user form was reopened. Copy the new link and send it to the form filler.',
		]);
	}

	/** GET /interviews/{id}/result — HR score and user score (percentages) and each interviewer's recommendation. */
	public function result(TrnInterviewModel $interview)
	{
		return $this->jsonTrue(['data' => $interview->result()]);
	}
}
