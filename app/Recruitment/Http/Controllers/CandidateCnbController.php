<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Enums\CandidateAction;
use App\Recruitment\Enums\CandidateForm;
use App\Recruitment\Enums\StepProgress;
use App\Recruitment\Http\Requests\CnbFormRequest;
use App\Recruitment\Models\TrnCandidateFormModel;
use App\Recruitment\Models\TrnCandidateModel;
use App\Recruitment\Support\CandidateFiles;
use App\Recruitment\Models\TrnOfferingModel;
use App\Recruitment\Support\CandidateHistory;
use App\Recruitment\Support\CnbFormDefinition;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * HR's read of the candidate's C&B form (trn_candidate_cnb) and pay slips. Every HR login may read it. It is confirmed twice, in order
 * (UAT 2026-12-03): the recruiter confirms or rejects it with the form review (CandidateFormController::review), then payroll
 * (recruitment_cnb_proposal.create) edits it when needed (changes lines, adds lines the candidate did not fill, removes its own added
 * lines) and confirms it here. A C&B proposal version waits for payroll's confirmation; payroll may take it back to edit again.
 */
class CandidateCnbController extends BaseController
{
	/**
	 * GET /candidates/{kode}/cnb — the form with its lines and pay slips. Created empty when the process has a C&B form and nobody
	 * opened it yet; 404 when the process has none.
	 */
	public function show(TrnCandidateModel $candidate)
	{
		if (!$candidate->cnb && !$candidate->forms()->where('jenis_form', CandidateForm::CnbForm->value)->exists()) {
			return $this->jsonFalse('The C&B form is not part of this candidate\'s process.', 404);
		}
		if (!$candidate->cnb) $candidate->cnb()->firstOrCreate([]);
		$candidate->load('cnb');

		return $this->jsonTrue(['data' => $candidate->cnb->present()]);
	}

	/**
	 * GET /candidates/{kode}/cnb/components (payroll) — the lines payroll may add to the C&B form (UAT 2026-12-03), each with its
	 * section: komponen = salary components (CnbFormDefinition::componentLines(), those already on the form included), lainnya = the
	 * Other lines the template lacks (the template's own Other lines are in definisi).
	 */
	public function components(TrnCandidateModel $candidate)
	{
		$lines = CnbFormDefinition::lines($candidate);
		$all = CnbFormDefinition::payrollLines($candidate, $lines);

		return $this->jsonTrue(['data' => [
			'komponen' => array_values(array_filter($all, fn(array $l): bool => $l['tambahan'] === 'komponen')),
			'lainnya' => array_values(array_filter($all, fn(array $l): bool => $l['tambahan'] === 'lainnya')),
		]]);
	}

	/**
	 * PUT /candidates/{kode}/cnb (payroll) — save the header and, when sent, every line, checked like the candidate's save
	 * (PortalCnbController::lines). Only after the recruiter confirmed the form and before payroll does (unconfirm payroll's
	 * confirmation first). A line that was already there keeps who created it (the candidate); a new line is created by payroll, which
	 * the screens show. A line left out is removed, but only lines payroll added: the candidate's own lines must stay (422).
	 */
	public function save(CnbFormRequest $request, TrnCandidateModel $candidate)
	{
		[$form, $error] = $this->payrollForm($candidate, false);
		if ($error) return $error;

		$data = $request->validated();
		$rows = array_key_exists('items', $data) ? PortalCnbController::lines($candidate, $data['items']) : null;
		$nik = $this->nik($request);
		$cnb = $candidate->cnb;
		$key = fn($row): string => $row['kode_field'] . '|' . $row['sisi'] . '|' . $row['urutan'];
		if ($rows !== null) {
			// the candidate's own lines (no created_by) cannot be removed, only changed
			$sentKeys = array_flip(array_map($key, $rows));
			$kept = $cnb->items()->whereNull('created_by')->get()->first(fn($item) => !isset($sentKeys[$key($item->toArray())]));
			if ($kept) {
				return $this->jsonFalse(['message' => "The candidate filled {$kept->kode_field} ({$kept->sisi}" . ($kept->urutan > 1 ? " #{$kept->urutan}" : '') . "): change it, it cannot be removed.", 'data' => ['field' => $kept->kode_field]], 422);
			}
		}
		DB::transaction(function () use ($cnb, $candidate, $form, $data, $rows, $nik, $key) {
			$cnb->update([...Arr::except($data, 'items'), 'updated_by' => $nik]);
			if ($rows !== null) {
				$existing = $cnb->items()->get()->keyBy(fn($item) => $key($item->toArray()));
				$sent = [];
				foreach ($rows as $row) {
					$sent[$key($row)] = true;
					$item = $existing[$key($row)] ?? null;
					if ($item) {
						$item->fill($row);
						if ($item->isDirty()) $item->fill(['updated_by' => $nik])->save();
					} else {
						$cnb->items()->create([...$row, 'created_by' => $nik, 'updated_by' => $nik]);
					}
				}
				foreach ($existing as $k => $item) {
					if (!isset($sent[$k])) $item->delete();
				}
			}
			CandidateHistory::log($candidate, CandidateAction::CnbFormEditedByPayroll, $form->tahapan, ['reference' => $cnb->id]);
		});

		return $this->jsonTrue(['data' => $cnb->present(), 'message' => 'C&B form saved. Confirm it again when you are done.']);
	}

	/**
	 * POST /candidates/{kode}/cnb/confirm (payroll) — the second confirmation, after the recruiter's (UAT 2026-12-03). C&B proposal
	 * versions can be made from then on.
	 */
	public function confirm(Request $request, TrnCandidateModel $candidate)
	{
		[$form, $error] = $this->payrollForm($candidate, false);
		if ($error) return $error;

		$nik = $this->nik($request);
		DB::transaction(function () use ($candidate, $form, $nik) {
			$candidate->cnb->update(['payroll_confirmed_by' => $nik, 'payroll_confirmed_at' => now(resolve('app_timezone')), 'updated_by' => $nik]);
			CandidateHistory::log($candidate, CandidateAction::CnbFormConfirmedByPayroll, $form->tahapan, ['reference' => $candidate->cnb->id]);
		});

		return $this->jsonTrue(['data' => $candidate->cnb->present(), 'message' => 'C&B form confirmed by payroll. You can make the C&B proposal now.']);
	}

	/**
	 * POST /candidates/{kode}/cnb/unconfirm (payroll) — take payroll's own confirmation back to edit the form again; the recruiter's
	 * confirmation stays. New C&B proposal versions wait until payroll confirms it again.
	 */
	public function unconfirm(Request $request, TrnCandidateModel $candidate)
	{
		[$form, $error] = $this->payrollForm($candidate, true);
		if ($error) return $error;

		$nik = $this->nik($request);
		DB::transaction(function () use ($candidate, $form, $nik) {
			$candidate->cnb->update(['payroll_confirmed_by' => null, 'payroll_confirmed_at' => null, 'updated_by' => $nik]);
			CandidateHistory::log($candidate, CandidateAction::CnbFormUnconfirmed, $form->tahapan, ['reference' => $candidate->cnb->id]);
		});

		return $this->jsonTrue(['data' => $candidate->cnb->present(), 'message' => 'Payroll confirmation taken back. Edit the C&B form, then confirm it again.']);
	}

	/** GET /candidates/{kode}/cnb/payslips/{payslip}/file */
	public function payslip(TrnCandidateModel $candidate, int $payslip)
	{
		$file = $candidate->cnb?->payslips()->findOrFail($payslip);
		if (!$file) return $this->jsonFalse('This candidate has not opened the C&B form yet.', 404);

		return $this->downloadFrom(CandidateFiles::diskOf($file->file_url, TrnOfferingModel::DISK), $file->file_url, 'Pay slip not found.', [], $file->file_nama_file);
	}

	/**
	 * The candidate's C&B form when payroll may act on it: in the process, the candidate in process, its step not passed, the recruiter
	 * has confirmed it (payroll comes second, UAT 2026-12-03) and payroll's own confirmation is $payrollConfirmed. Returns [form, null]
	 * or [null, error response].
	 *
	 * @return array{0: ?TrnCandidateFormModel, 1: ?JsonResponse}
	 */
	private function payrollForm(TrnCandidateModel $candidate, bool $payrollConfirmed): array
	{
		/** @var ?TrnCandidateFormModel $form */
		$form = $candidate->forms()->where('jenis_form', CandidateForm::CnbForm->value)->first();
		if (!$form || !$candidate->cnb) return [null, $this->jsonFalse('The C&B form is not part of this candidate\'s process.', 404)];
		if (!$candidate->isInProcess()) return [null, $this->jsonFalse("A candidate who is {$candidate->status_rekrutmen->value} can no longer have the C&B form changed.", 409)];
		if ($candidate->stepProgress($form->tahapan)['progress'] === StepProgress::Passed) {
			return [null, $this->jsonFalse("The {$form->tahapan->value} step has already passed, so the C&B form can no longer change.", 409)];
		}
		$now = $candidate->formStatus($form);
		if ($now !== TrnCandidateFormModel::CONFIRMED) {
			$message = match ($now) {
				'not_started' => 'The candidate has not submitted the C&B form yet.',
				TrnCandidateFormModel::REJECTED => 'The C&B form was sent back to the candidate.',
				default => 'The recruiter has not confirmed the C&B form yet. Payroll confirms it after the recruiter.',
			};

			return [null, $this->jsonFalse($message, 409)];
		}
		if ($candidate->cnb->isPayrollConfirmed() !== $payrollConfirmed) {
			return [null, $this->jsonFalse($payrollConfirmed
				? 'Payroll has not confirmed the C&B form.'
				: 'Payroll has already confirmed the C&B form. Unconfirm it first to change it.', 409)];
		}

		return [$form, null];
	}
}
