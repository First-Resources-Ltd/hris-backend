<?php

namespace App\Recruitment\Support;

use App\Recruitment\Enums\CandidateForm;
use App\Recruitment\Enums\RecruitmentStatus;
use App\Recruitment\Enums\RecruitmentStep;
use App\Recruitment\Models\MstRecruitmentTemplateModel;
use App\Recruitment\Models\TrnCandidateModel;
use Illuminate\Support\Facades\DB;

/**
 * A template edit reaches the candidates still in process who were picked with it (the user's call, 2026-10-30; before, a
 * candidate's process stayed as copied). Their steps and forms follow the template: steps not in it any more go, unless already
 * decided (passed / failed: kept as history, with their date, in their place); new steps come in; the stages are numbered as the
 * template has them. A form follows its step; a form already submitted or reviewed is never removed.
 */
class CandidateProcessSync
{
	/** Every candidate in process picked with $template. */
	public static function template(MstRecruitmentTemplateModel $template, ?string $nik): void
	{
		TrnCandidateModel::where('kode_recruitment_template', $template->kode)
			->where('status_rekrutmen', RecruitmentStatus::InProcess->value)
			->get()->each(fn(TrnCandidateModel $candidate) => self::candidate($candidate, $template, $nik));
	}

	public static function candidate(TrnCandidateModel $candidate, MstRecruitmentTemplateModel $template, ?string $nik): void
	{
		DB::transaction(function () use ($candidate, $template, $nik) {
			$templateSteps = $template->steps()->with('forms')->get();
			$wanted = $templateSteps->keyBy(fn($step) => $step->tahapan->value);
			$rows = $candidate->steps()->get()->keyBy(fn($row) => $row->tahapan->value);
			$decided = fn($row) => $row && $row->hasil !== null;

			// the stages: the template's, with each decided step it no longer has right after the step it followed
			$stages = $templateSteps->groupBy('urutan')->sortKeys()->map(fn($steps) => $steps->map(fn($s) => $s->tahapan->value)->all())->values()->all();
			$old = $rows->sortBy('urutan')->values();
			foreach ($old as $i => $row) {
				$tahapan = $row->tahapan->value;
				if ($wanted->has($tahapan) || !$decided($row)) continue;
				$anchor = null;
				for ($j = $i - 1; $j >= 0 && $anchor === null; $j--) {
					if ($wanted->has($old[$j]->tahapan->value)) $anchor = $old[$j]->tahapan->value;
				}
				$at = 0;
				if ($anchor !== null) {
					foreach ($stages as $k => $stage) if (in_array($anchor, $stage, true)) $at = $k + 1;
					// after the extras already placed behind the same anchor
					while (isset($stages[$at]) && count($stages[$at]) === 1 && !$wanted->has($stages[$at][0])) $at++;
				}
				array_splice($stages, $at, 0, [[$tahapan]]);
			}

			$keep = [];
			foreach ($stages as $k => $stage) {
				foreach ($stage as $tahapan) {
					$keep[] = $tahapan;
					$row = $rows->get($tahapan);
					if ($row) {
						if ((int) $row->urutan !== $k + 1) $row->update(['urutan' => $k + 1, 'updated_by' => $nik]);
					} else {
						$candidate->steps()->create(['tahapan' => $tahapan, 'urutan' => $k + 1, 'created_by' => $nik, 'updated_by' => $nik]);
					}
				}
			}
			foreach ($rows as $tahapan => $row) {
				if (in_array($tahapan, $keep, true)) continue;
				// screening waiting for the PTK's users goes with its approval (HRIS asked HR to confirm first)
				if ($tahapan === RecruitmentStep::Screening->value) ScreeningReview::cancel($candidate, $nik, 'Screening was removed from the recruitment template.');
				$row->delete();
			}

			// forms: the template's on each step not decided yet; others go when nothing was sent or reviewed
			$forms = $candidate->forms()->get();
			// a screening waiting for the PTK's users keeps its forms, like a decided step
			$waiting = ScreeningReview::pending($candidate) !== null;
			$open = fn(string $tahapan) => !$decided($rows->get($tahapan)) && !($waiting && $tahapan === RecruitmentStep::Screening->value);
			$templateForms = [];
			foreach ($templateSteps as $step) {
				$tahapan = $step->tahapan->value;
				foreach ($step->forms as $form) {
					$templateForms[] = $form->kode_form;
					$row = $forms->first(fn($f) => $f->kode_form === $form->kode_form);
					if ($row) {
						if ($row->tahapan->value !== $tahapan && $open($row->tahapan->value) && $open($tahapan)) {
							$row->update(['tahapan' => $tahapan, 'updated_by' => $nik]);
						}
					} elseif ($open($tahapan)) {
						$fromApplication = $form->jenis_form === CandidateForm::ProfileForm;
						$candidate->forms()->create([
							'jenis_form' => $form->jenis_form, 'kode_form' => $form->kode_form, 'tahapan' => $tahapan,
							'submitted_at' => $fromApplication ? $candidate->created_at : null, 'created_by' => $nik, 'updated_by' => $nik,
						]);
					}
				}
			}
			foreach ($forms as $form) {
				$untouched = $form->submitted_at === null && $form->keputusan === null && $form->reviewed_at === null;
				$stepGone = !in_array($form->tahapan->value, $keep, true);
				$formGone = !in_array($form->kode_form, $templateForms, true) && $open($form->tahapan->value);
				if (($stepGone || $formGone) && $untouched) $form->delete();
			}

			$candidate->refresh()->recalculateRecruitmentStatus($nik);
		});
	}
}
