<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Enums\CandidateAction;
use App\Recruitment\Enums\CandidateForm;
use App\Recruitment\Enums\OfferingProposalStatus;
use App\Recruitment\Enums\RecruitmentStatus;
use App\Recruitment\Enums\RecruitmentStep;
use App\Recruitment\Enums\StepProgress;
use App\Recruitment\Http\Requests\FormReviewRequest;
use App\Recruitment\Models\TrnCandidateFormModel;
use App\Recruitment\Models\TrnCandidateModel;
use App\Recruitment\Support\CandidateHistory;
use App\Recruitment\Support\RecruiterScope;
use App\Recruitment\Support\ScreeningReview;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * HR's review of the forms of a candidate's process (trn_candidate_form). HR decides by hand; the system never does. A rejected
 * form goes back to the candidate (the application form and the C&B form are unlocked, the profile form waits for a new
 * submission in Portal 2). The administration form is reviewed document by document (/document-administrations).
 */
class CandidateFormController extends BaseController
{
	/** GET /candidates/{kode}/forms — the forms of the candidate's process with their status, step and stage. */
	public function index(TrnCandidateModel $candidate)
	{
		$stageOf = $candidate->steps()->get()->mapWithKeys(fn($step) => [$step->tahapan->value => $step->urutan]);

		return $this->jsonTrue(['data' => $candidate->forms()->get()->map(fn($form) => [
			...$candidate->presentForm($form),
			'tahapan' => $form->tahapan,
			'urutan' => $stageOf[$form->tahapan->value] ?? null,
		])->values()]);
	}

	/**
	 * GET /candidate-forms?jenis_form=&per_page= — HR's queue: submitted forms waiting for a decision, of candidates in process,
	 * oldest submission first. The administration form is left out (its documents are reviewed one by one).
	 */
	public function queue(Request $request, RecruiterScope $scope)
	{
		$jenis = $request->query('jenis_form');
		if ($jenis !== null && $jenis !== '' && (!CandidateForm::tryFrom($jenis) || in_array($jenis, [CandidateForm::AdministrationForm->value, CandidateForm::ProfileForm->value], true))) {
			return $this->jsonFalse('jenis_form must be one of: application_form, cnb_form.');
		}

		$rows = TrnCandidateFormModel::with('candidate')
			->where(fn($q) => $q->whereNull('jenis_form')->orWhere('jenis_form', '!=', CandidateForm::AdministrationForm->value))
			->when($jenis, fn($q) => $q->where('jenis_form', $jenis))
			->whereHas('candidate', fn($q) => $q->where('status_rekrutmen', RecruitmentStatus::InProcess->value)
				// a recruiter sees the forms of the candidates of their own PTKs only
				->when(!$scope->seesAll($request, 'recruitment_process'), fn($q) => $q->whereIn('kode_talent_request', $scope->ownPtkCodes($request))))
			->get()
			->map(fn($form) => ['form' => $form, 'view' => $form->candidate->presentForm($form)])
			->filter(fn($row) => $row['view']['status'] === 'submitted')
			->sortBy(fn($row) => $row['view']['submitted_at'])
			->map(fn($row) => [
				...$row['view'],
				'tahapan' => $row['form']->tahapan,
				'candidate' => ['kode' => $row['form']->kode_candidate, 'nama' => $row['form']->candidate->fullName(), 'kode_talent_request' => $row['form']->candidate->kode_talent_request],
			])->values();

		$perPage = $this->perPage($request);
		$page = max((int) $request->query('page', 1), 1);

		return $this->jsonPaginated(new LengthAwarePaginator($rows->forPage($page, $perPage)->values()->all(), $rows->count(), $perPage, $page));
	}

	/**
	 * POST /candidates/{kode}/forms/{jenis_form}/review {keputusan: confirmed|rejected, submitted_at, catatan?} — 404 when the form is
	 * not in the process; 409 for the administration form, a candidate not in process, a form that is not waiting for a decision,
	 * a form of a step that already passed, a stale submitted_at (the candidate submitted again since), or rejecting a C&B form
	 * after a version went to VP HR. Confirming the last form of a step can pass the step.
	 */
	public function review(FormReviewRequest $request, TrnCandidateModel $candidate, string $jenisForm)
	{
		$type = CandidateForm::tryFrom($jenisForm);
		// a kind of form (jenis_form) or, for a custom form, its kode_form
		$form = $type ? $candidate->forms()->where('jenis_form', $type->value)->first() : $candidate->forms()->where('kode_form', $jenisForm)->first();
		if (!$form) return $this->jsonFalse("The $jenisForm form is not in this candidate's process.", 404);
		if ($type === CandidateForm::AdministrationForm) {
			return $this->jsonFalse('The administration form is reviewed document by document (/document-administrations).', 409);
		}
		if ($type === CandidateForm::ProfileForm) {
			return $this->jsonFalse('The profile form needs no review. Edit the candidate data instead.', 409);
		}
		if (!$candidate->isInProcess()) return $this->jsonFalse("A candidate who is {$candidate->status_rekrutmen->value} can no longer have forms reviewed.", 409);
		if ($candidate->stepProgress($form->tahapan)['progress'] === StepProgress::Passed) {
			return $this->jsonFalse("The {$form->tahapan->value} step has already passed, so its forms can no longer change.", 409);
		}
		// screening sent to the PTK users: its forms are locked until they decide
		if ($form->tahapan === RecruitmentStep::Screening && ScreeningReview::pending($candidate)) {
			return $this->jsonFalse(['message' => 'Screening is waiting for the approval of the PTK users, so its forms are locked.', 'data' => ['reason' => 'waiting_user']], 409);
		}
		$status = $candidate->formStatus($form);
		if ($status !== 'submitted') return $this->jsonFalse("This form is $status, not waiting for a decision.", 409);
		$submitted = $candidate->formSubmittedAt($form);
		if ($submitted !== $request->validated('submitted_at')) {
			return $this->jsonFalse('The candidate has submitted this form again since you opened it. Reload it first.', 409);
		}

		$data = $request->validated();
		// the C&B form is confirmed / rejected here by the recruiter (UAT 2026-12-01); payroll confirms it after the recruiter with
		// POST /candidates/{kode}/cnb/confirm (UAT 2026-12-03)
		$scope = app(\App\Recruitment\Support\RecruiterScope::class);
		$confirming = $data['keputusan'] !== 'rejected';
		if ($type === CandidateForm::CnbForm && !$scope->reviewsCnbForm($request, $confirming)) {
			return $this->jsonFalse('Only the recruiter confirms or rejects the C&B form here; payroll confirms it after the recruiter.', 403);
		}
		$sentToVpHr = $type === CandidateForm::CnbForm && $candidate->offerings()
			->whereHas('proposals', fn($q) => $q->where('status', '!=', OfferingProposalStatus::Draft->value))->exists();
		if ($data['keputusan'] === 'rejected' && $sentToVpHr) {
			return $this->jsonFalse('A version has already been sent to VP HR, so the C&B form can no longer be rejected.', 409);
		}

		$nik = $this->nik($request);
		DB::transaction(function () use ($candidate, $form, $type, $data, $submitted, $nik) {
			$now = now(resolve('app_timezone'));
			$form->update([
				'keputusan' => $data['keputusan'], 'keputusan_submitted_at' => $submitted, 'catatan' => $data['catatan'] ?? null,
				'reviewed_by' => $nik, 'reviewed_at' => $now, 'updated_by' => $nik,
			]);
			if ($data['keputusan'] === 'rejected') {
				// back to the candidate: unlock what they submitted
				match ($type) {
					CandidateForm::ApplicationForm => $candidate->update(['portal_submitted_at' => null, 'updated_by' => $nik]),
					CandidateForm::CnbForm => $candidate->cnb?->update(['submitted_at' => null, 'payroll_confirmed_by' => null, 'payroll_confirmed_at' => null, 'updated_by' => $nik]),
					default => $form->update(['submitted_at' => null]),
				};
			}
			CandidateHistory::log($candidate, $data['keputusan'] === 'rejected' ? CandidateAction::FormRejected : CandidateAction::FormConfirmed, $form->tahapan, [
				'note' => $type->value . (isset($data['catatan']) ? ": {$data['catatan']}" : ''),
			]);
			$candidate->recalculateRecruitmentStatus($nik);
		});

		return $this->jsonTrue([
			'data' => [...$candidate->presentForm($form->refresh()), 'tahapan' => $form->tahapan],
			'message' => $data['keputusan'] === 'rejected' ? 'Form rejected: the candidate has to submit it again.' : 'Form confirmed.',
		]);
	}
}
