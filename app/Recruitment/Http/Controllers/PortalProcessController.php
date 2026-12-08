<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Enums\CandidateAction;
use App\Recruitment\Enums\CandidateForm;
use App\Recruitment\Enums\StepProgress;
use App\Recruitment\Models\TrnCandidateFormModel;
use App\Recruitment\Models\TrnCandidateModel;
use App\Recruitment\Support\CandidateHistory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Portal 2: the candidate's own process. The candidate sees every stage and step; the forms of the open stage (steps not passed
 * yet) can be filled in, earlier ones are view-only, and later stages show no forms yet.
 */
class PortalProcessController extends BaseController
{
	/** Fields of the profile form sent with the submit (trn_candidate). */
	private const PROFILE_FIELDS = ['nama_depan', 'nama_belakang', 'no_hp', 'kode_domisili', 'is_fresh_graduate', 'tahun_pengalaman', 'kode_posisi'];

	/**
	 * GET /portal/process — {status_rekrutmen, stages: [{urutan, open, passed, steps: [{tahapan, progress, forms}]}]}. A form is
	 * {jenis_form, status, submitted_at, catatan (why HR rejected it), editable}; forms of a stage that has not opened are left out.
	 */
	public function show(TrnCandidateModel $candidate)
	{
		return $this->jsonTrue(['data' => ['status_rekrutmen' => $candidate->status_rekrutmen, 'stages' => self::portalStages($candidate)]]);
	}

	/** The stages as the candidate may see them (also in GET /portal/status). */
	public static function portalStages(TrnCandidateModel $candidate): array
	{
		return array_map(fn($stage) => [
			'urutan' => $stage['urutan'],
			'open' => $stage['open'],
			'passed' => $stage['passed'],
			'steps' => array_map(fn($step) => [
				'tahapan' => $step['tahapan'],
				'progress' => $step['progress'],
				'forms' => $stage['open'] ? array_map(fn($form) => [
					'jenis_form' => $form['jenis_form'],
					'status' => $form['status'],
					'submitted_at' => $form['submitted_at'],
					'catatan' => $form['status'] === 'rejected' ? $form['catatan'] : null,
					'editable' => $step['progress'] !== StepProgress::Passed && in_array($form['status'], ['not_started', 'rejected'], true),
				], $step['forms']) : [],
			], $stage['steps']),
		], $candidate->stages());
	}

	/**
	 * POST /portal/forms/{jenis_form}/submit {nama_depan?, nama_belakang?, no_hp?, kode_domisili?, is_fresh_graduate?, tahun_pengalaman?,
	 * kode_posisi?} — submits the profile form again after HR rejected it, with these fields. The other forms have their own submit
	 * (application form: POST /portal/submit, C&B: POST /portal/cnb/submit, documents: uploads).
	 * 404 for a form not in the process; 409 when it cannot be sent now (not rejected), its stage is not open or the candidate is not
	 * in process.
	 */
	public function submit(Request $request, TrnCandidateModel $candidate, string $jenisForm)
	{
		$type = CandidateForm::tryFrom($jenisForm);
		if ($type !== CandidateForm::ProfileForm) {
			return $this->jsonFalse('Only the profile form is submitted here.', 404);
		}
		$form = $candidate->forms()->where('jenis_form', $type->value)->first();
		if (!$form) return $this->jsonFalse('This form is not part of your process.', 404);
		if (!$candidate->isInProcess()) return $this->jsonFalse(['message' => 'Your process is over: this form can no longer change.', 'data' => ['reason' => 'process_over']], 409);
		if ($candidate->stepBlockers($form->tahapan)) return $this->jsonFalse(['message' => 'This form is not open yet.', 'data' => ['reason' => 'not_open']], 409);
		if ($candidate->formStatus($form) !== TrnCandidateFormModel::REJECTED) return $this->jsonFalse(['message' => 'This form can only be submitted again after HR sends it back.', 'data' => ['reason' => 'not_returned']], 409);

		$validator = validator($request->all(), [
			'nama_depan' => ['sometimes', 'string', 'max:100'],
			'nama_belakang' => ['nullable', 'string', 'max:100'],
			'no_hp' => ['sometimes', 'string', 'max:20'],
			'kode_domisili' => ['sometimes', 'string', Rule::exists('hr_master_2026.mst_provinsi', 'kode')],
			'is_fresh_graduate' => ['sometimes', 'boolean'],
			'tahun_pengalaman' => ['sometimes', 'numeric', 'min:0', 'max:999.9'],
			'kode_posisi' => ['nullable', 'string', Rule::exists('hr_master_2026.mst_posisi', 'kode')],
		]);
		if ($validator->fails()) return $this->jsonFalse(['message' => 'Form validation failed.', 'data' => $validator->errors()->getMessages()]);

		DB::transaction(function () use ($candidate, $form, $type, $validator) {
			$changes = array_intersect_key($validator->validated(), array_flip(self::PROFILE_FIELDS));
			if ($changes) $candidate->update($changes);
			$form->update(['submitted_at' => now(resolve('app_timezone'))]);
			CandidateHistory::log($candidate, CandidateAction::FormSubmitted, $form->tahapan, ['note' => $type->value]);
		});

		return $this->jsonTrue(['data' => $candidate->presentForm($form->refresh()), 'message' => 'Your form has been submitted.']);
	}
}
