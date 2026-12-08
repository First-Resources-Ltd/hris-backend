<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Enums\CandidateAction;
use App\Recruitment\Support\CandidateFiles;
use App\Recruitment\Enums\CandidateForm;
use App\Recruitment\Support\CnbFormDefinition;
use Illuminate\Http\Exceptions\HttpResponseException;
use App\Recruitment\Enums\RecruitmentStep;
use App\Recruitment\Http\Requests\CnbFormRequest;
use App\Recruitment\Http\Requests\OfferingUploadRequest;
use App\Recruitment\Models\TrnCandidateCnbModel;
use App\Recruitment\Models\TrnCandidateCnbPayslipModel;
use App\Recruitment\Models\TrnCandidateFormModel;
use App\Recruitment\Models\TrnCandidateModel;
use App\Recruitment\Models\TrnOfferingModel;
use App\Recruitment\Support\CandidateHistory;
use App\Recruitment\Support\ScreeningReview;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Portal 2 (/portal/cnb): the candidate fills in the C&B form with pay slips and submits it. The form is a template form: it is
 * open when its step's stage is open, HR confirms or rejects it (CandidateFormController::review), and a rejection unlocks it. A
 * process whose template has no C&B form answers 404. These routes ignore the profile form's submit lock.
 */
class PortalCnbController extends BaseController
{
	/** GET /portal/cnb — the form, lines and pay slips; the position and company are suggested while it was never saved. */
	public function show(TrnCandidateModel $candidate)
	{
		[$cnb, $error] = $this->form($candidate);
		if ($error) return $error;

		return $this->jsonTrue(['data' => $cnb->present()]);
	}

	/** PUT /portal/cnb — save the header and, when sent, replace every line (checked against the candidate's template). */
	public function save(CnbFormRequest $request, TrnCandidateModel $candidate)
	{
		[$cnb, $error] = $this->editable($candidate);
		if ($error) return $error;

		$data = $request->validated();
		$rows = array_key_exists('items', $data) ? self::lines($candidate, $data['items']) : null;
		DB::transaction(function () use ($cnb, $data, $rows) {
			$cnb->update(Arr::except($data, 'items'));
			if ($rows === null) return;

			$cnb->items()->delete();
			foreach ($rows as $row) $cnb->items()->create($row);
		});

		return $this->jsonTrue(['data' => $cnb->present(), 'message' => $this->forActor('Your C&B form has been saved.')]);
	}

	/**
	 * POST /portal/cnb/payslips (multipart, file, urutan) — the pay slip of a slot (1 = the latest month, 2 = the month before,
	 * UAT 2026-11-30), while the form can be edited. A new file replaces the slot's earlier one.
	 */
	public function uploadPayslip(OfferingUploadRequest $request, TrnCandidateModel $candidate)
	{
		[$cnb, $error] = $this->editable($candidate);
		if ($error) return $error;

		$slot = (int) $request->validated('urutan');
		$upload = $request->file('file');
		$path = CandidateFiles::store($upload, CandidateFiles::SLIP_GAJI, $candidate->kode);
		$old = null;
		try {
			DB::transaction(function () use ($cnb, $slot, $upload, $path, &$old) {
				$old = $cnb->payslips()->where('urutan', $slot)->lockForUpdate()->first();
				$old?->delete();
				$cnb->payslips()->create([
					'urutan' => $slot,
					'file_url' => $path,
					'file_nama_file' => $upload->getClientOriginalName(),
					'file_uploaded_at' => now(resolve('app_timezone')),
				]);
			});
		} catch (\Throwable $e) {
			CandidateFiles::delete($path, TrnOfferingModel::DISK);
			throw $e;
		}
		if ($old) CandidateFiles::delete($old->file_url, TrnOfferingModel::DISK);
		$cnb->unsetRelation('payslips');

		return $this->jsonTrue(['data' => $cnb->present(), 'message' => $this->forActor('Your pay slip has been uploaded.')]);
	}

	/** DELETE /portal/cnb/payslips/{id} — while the form can be edited. */
	public function deletePayslip(TrnCandidateModel $candidate, int $id)
	{
		[$cnb, $error] = $this->editable($candidate);
		if ($error) return $error;

		$payslip = $cnb->payslips()->findOrFail($id);
		$payslip->delete();
		CandidateFiles::delete($payslip->file_url, TrnOfferingModel::DISK);

		return $this->jsonTrue(['data' => $cnb->present(), 'message' => $this->forActor('Your pay slip has been deleted.')]);
	}

	/** GET /portal/cnb/payslips/{id}/file — one of the candidate's own pay slips, whatever the form's status. */
	public function payslipFile(TrnCandidateModel $candidate, int $id)
	{
		[$cnb, $error] = $this->form($candidate);
		if ($error) return $error;

		$payslip = $cnb->payslips()->findOrFail($id);

		return $this->downloadFrom(CandidateFiles::diskOf($payslip->file_url, TrnOfferingModel::DISK), $payslip->file_url, 'Pay slip not found.', [], $payslip->file_nama_file);
	}

	/** POST /portal/cnb/submit — locks the form for HR's review. 422 {missing} lists what is still empty. */
	public function submit(TrnCandidateModel $candidate)
	{
		[$cnb, $error, $form] = $this->editable($candidate);
		if ($error) return $error;

		if ($missing = $cnb->missing((bool) $candidate->is_fresh_graduate)) {
			return response()->json(['success' => false, 'message' => 'Your C&B form is incomplete.', 'data' => ['missing' => $missing]], 422);
		}

		DB::transaction(function () use ($cnb, $candidate, $form) {
			$cnb->update(['submitted_at' => now(resolve('app_timezone'))]);
			CandidateHistory::log($candidate, CandidateAction::CnbFormSubmitted, $form->tahapan, ['reference' => $cnb->id]);
		});

		return $this->jsonTrue(['data' => $cnb->present(), 'message' => $this->forActor('Your C&B form has been submitted.')]);
	}

	/**
	 * The rows to store for the sent lines, checked against the candidate's C&B form template: a known line (kode_field, or the old
	 * kode_komponen), only its input type's columns, at most its repeats, each line and side once, and a name on a filled repeatable
	 * line. The server fills kode_komponen_gaji and nama_komponen from the template (the candidate's name on a repeatable line: the
	 * sent nama_komponen, or where older screens put it: nama, or keterangan on an amount line).
	 * 400 with the errors by line, like a request validation. Also used by payroll's edit (CandidateCnbController::save).
	 */
	public static function lines(TrnCandidateModel $candidate, array $items): array
	{
		$definition = CnbFormDefinition::lines($candidate);
		// lines payroll may add (UAT 2026-12-03): the Other line of each section, and salary components ("#<kode>")
		$components = [];
		foreach ($items as $line) {
			$key = (string) ($line['kode_field'] ?? $line['kode_komponen'] ?? '');
			if (str_starts_with($key, CnbFormDefinition::COMPONENT_PREFIX)) $components[] = substr($key, 1);
		}
		$definition = CnbFormDefinition::merge($definition, CnbFormDefinition::payrollLines($candidate, $definition, array_values(array_unique($components))));
		$thpSection = $definition['thp_lainnya']['seksi'] ?? null;
		$errors = [];
		$rows = [];
		$seen = [];
		foreach ($items as $i => $line) {
			$key = (string) ($line['kode_field'] ?? $line['kode_komponen'] ?? '');
			$def = $definition[$key] ?? null;
			if (!$def) {
				$errors["items.$i.kode_field"][] = str_starts_with($key, CnbFormDefinition::COMPONENT_PREFIX)
					? 'Salary component ' . substr($key, 1) . ' cannot be added: it is not an active salary component, or the form has its own line for it.'
					: "Unknown line: $key.";
				continue;
			}
			$urutan = (int) ($line['urutan'] ?? 1);
			if ($urutan < 1 || $urutan > $def['maks_baris']) $errors["items.$i.urutan"][] = "$key has at most {$def['maks_baris']} line(s).";
			$seenKey = "$key|{$line['sisi']}|$urutan";
			if (isset($seen[$seenKey])) $errors["items.$i"][] = 'This line and side appear twice.';
			$seen[$seenKey] = true;

			// an old screen sends the name of a repeatable amount line in keterangan, and of a benefit line in nama
			$name = $def['berulang']
				? trim((string) ($line['nama_komponen'] ?? $line['nama'] ?? ($def['cnb_isian'] === 'amount' ? ($line['keterangan'] ?? '') : '')))
				: $def['label'];
			$values = Arr::only($line, $def['kolom']);
			if ($def['berulang'] && $def['cnb_isian'] === 'amount') unset($values['keterangan']);
			// B (take home pay): its lines are always nett
			if ($def['seksi'] === $thpSection && array_key_exists('basis', $values)) $values['basis'] = 'nett';
			$filled = array_filter($values, fn($v) => $v !== null && $v !== '');
			foreach (['basis', 'jumlah', 'ya_tidak', 'hari', 'tenor_tahun', 'keterangan'] as $column) {
				if (!in_array($column, $def['kolom'], true) && ($line[$column] ?? null) !== null && !($column === 'keterangan' && $def['berulang'])) {
					$errors["items.$i.$column"][] = "$key does not take $column.";
				}
			}
			if ($def['berulang'] && $filled && $name === '') $errors["items.$i.nama_komponen"][] = 'Give this line a name.';
			// minus only on an Other line (repeatable amount, no payroll code; the user, 2026-12-04)
			$isOther = $def['berulang'] && $def['cnb_isian'] === 'amount' && !$def['kode_komponen_gaji'];
			if (is_numeric($values['jumlah'] ?? null) && $values['jumlah'] < 0 && !$isOther) $errors["items.$i.jumlah"][] = "$key cannot be negative: only an Other line can.";

			$rows[] = [
				'kode_field' => $key,
				'kode_komponen_gaji' => $def['kode_komponen_gaji'],
				'nama_komponen' => $name !== '' ? $name : $def['label'],
				'sisi' => $line['sisi'],
				'urutan' => $urutan,
				...$values,
			];
		}
		if ($errors) {
			throw new HttpResponseException(response()->json(['success' => false, 'message' => 'C&B form validation failed.', 'data' => $errors], 400));
		}

		return $rows;
	}

	/**
	 * [form, error, formRow]: the candidate's C&B form (created empty on first use), or a 404 when the process has none.
	 * @return array{0: ?TrnCandidateCnbModel, 1: mixed, 2: ?TrnCandidateFormModel}
	 */
	private function form(TrnCandidateModel $candidate): array
	{
		$form = $candidate->forms()->where('jenis_form', CandidateForm::CnbForm->value)->first();
		if (!$form) return [null, $this->jsonFalse('The C&B form is not part of your process.', 404), null];

		$cnb = $candidate->cnb()->firstOrCreate([]);

		return [$cnb, null, $form];
	}

	/**
	 * The form when it can be changed, else an error. data.reason tells the career site which 409 it is: process_over, not_open
	 * (its stage has not opened, or screening waits for the PTK users), submitted (waiting for HR) or not_returned (HR confirmed it).
	 * @return array{0: ?TrnCandidateCnbModel, 1: mixed, 2: ?TrnCandidateFormModel}
	 */
	private function editable(TrnCandidateModel $candidate): array
	{
		[$cnb, $error, $form] = $this->form($candidate);
		if ($error) return [null, $error, null];

		if (!$candidate->isInProcess()) {
			return [$cnb, $this->jsonFalse(['message' => $this->forActor('Your process is over: this form can no longer change.'), 'data' => ['reason' => 'process_over']], 409), $form];
		}
		if ($candidate->stepBlockers($form->tahapan) || ($form->tahapan === RecruitmentStep::Screening && ScreeningReview::pending($candidate))) {
			return [$cnb, $this->jsonFalse(['message' => 'The C&B form is not open yet.', 'data' => ['reason' => 'not_open']], 409), $form];
		}
		$status = $candidate->formStatus($form);
		if ($status === 'submitted') {
			return [$cnb, $this->jsonFalse(['message' => $this->forActor('Your C&B form has been submitted and is waiting for HR.'), 'data' => ['reason' => 'submitted']], 409), $form];
		}
		if ($status === TrnCandidateFormModel::CONFIRMED) {
			return [$cnb, $this->jsonFalse(['message' => $this->forActor('HR has confirmed your C&B form: it can no longer change.'), 'data' => ['reason' => 'not_returned']], 409), $form];
		}

		return [$cnb, null, $form];
	}
}
