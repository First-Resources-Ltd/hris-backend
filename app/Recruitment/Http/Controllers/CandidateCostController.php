<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Enums\CandidateAction;
use App\Recruitment\Enums\OnboardingStatus;
use App\Recruitment\Enums\RecruitmentStep;
use App\Recruitment\Enums\StepProgress;
use App\Recruitment\Models\MstRecruitmentCostModel;
use App\Recruitment\Models\TrnCandidateCostModel;
use App\Recruitment\Models\TrnCandidateModel;
use App\Recruitment\Support\CandidateCosts;
use App\Recruitment\Support\CandidateHistory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The recruitment cost amounts of a candidate, typed on the step of each item (trn_candidate_cost). They show on
 * GET /candidates/{kode}/process as `costs`. Only while the candidate is in process and the step is open and undecided.
 */
class CandidateCostController extends BaseController
{
	/**
	 * PUT /candidates/{kode}/costs {items: [{kode, jumlah}]} — saves every amount of the form at once (UAT 2026-11-26): a number
	 * (0 allowed: nothing was spent) is kept, an empty one clears the amount. Every item must be editable (its step open and
	 * undecided, the onboarding costs not submitted), else nothing is saved.
	 */
	public function bulk(Request $request, TrnCandidateModel $candidate): mixed
	{
		$validator = validator($request->all(), [
			'items' => ['required', 'array', 'min:1'],
			'items.*.kode' => ['required', 'string', 'distinct'],
			'items.*.jumlah' => ['nullable', 'numeric', 'min:0', 'max:9999999999999'],
		], ['items.*.jumlah.min' => 'An amount cannot be below 0.']);
		if ($validator->fails()) return $this->jsonFalse(['message' => $validator->errors()->first(), 'data' => $validator->errors()->getMessages()], 400);

		$items = collect($request->input('items'))->keyBy('kode');
		$masters = MstRecruitmentCostModel::whereIn('kode', $items->keys())->get()->keyBy('kode');
		$rows = TrnCandidateCostModel::where('kode_candidate', $candidate->kode)->whereIn('kode_recruitment_cost', $items->keys())->get()->keyBy('kode_recruitment_cost');
		$changes = [];
		foreach ($items as $kode => $item) {
			$cost = $masters->get($kode);
			if (!$cost) return $this->jsonFalse("The recruitment cost item $kode does not exist.", 404);
			$row = $rows->get($kode);
			$jumlah = ($item['jumlah'] ?? null) === null || $item['jumlah'] === '' ? null : (float) $item['jumlah'];
			// unchanged rows are left alone (no history line)
			if ($jumlah === ($row ? (float) $row->jumlah : null)) continue;
			if (!$row && !$cost->aktif) return $this->jsonFalse("The recruitment cost item {$cost->nama} is inactive.", 409);
			[$step, $response] = $this->editStep($candidate, $cost, $row);
			if ($response) return $response;
			$changes[] = [$cost, $row, $step, $jumlah];
		}

		$nik = $this->nik($request);
		DB::transaction(function () use ($candidate, $changes, $nik) {
			foreach ($changes as [$cost, $row, $step, $jumlah]) {
				if ($jumlah === null) {
					$row?->delete();
				} elseif ($row) {
					$row->update(['jumlah' => $jumlah, 'updated_by' => $nik]);
				} else {
					TrnCandidateCostModel::create([
						'kode_candidate' => $candidate->kode, 'kode_recruitment_cost' => $cost->kode, 'tahapan' => $step, 'tipe' => $cost->tipe,
						'jumlah' => $jumlah, 'created_by' => $nik, 'updated_by' => $nik,
					]);
				}
				$note = $jumlah === null ? 'cleared' : number_format($jumlah, 0, ',', '.');
				CandidateHistory::log($candidate, CandidateAction::CostRecorded, $step, ['from' => null, 'to' => null, 'note' => "{$cost->nama}: $note"]);
			}
		});

		return $this->jsonTrue(['message' => $changes ? 'Recruitment cost saved.' : 'Nothing changed.']);
	}

	/** PUT /candidates/{kode}/costs/{item} {jumlah} — saves the amount (more than 0), with the item's current step and type. */
	public function update(Request $request, TrnCandidateModel $candidate, string $item): mixed
	{
		$cost = MstRecruitmentCostModel::find($item);
		if (!$cost) return $this->jsonFalse('This recruitment cost item does not exist.', 404);
		$row = TrnCandidateCostModel::where('kode_candidate', $candidate->kode)->where('kode_recruitment_cost', $item)->first();
		if (!$row && !$cost->aktif) return $this->jsonFalse('This recruitment cost item is inactive.', 409);

		$validator = validator($request->all(), ['jumlah' => ['required', 'numeric', 'gt:0', 'max:9999999999999']], [
			'jumlah.required' => 'Type the amount.', 'jumlah.gt' => 'The amount must be more than 0.',
		]);
		if ($validator->fails()) return $this->jsonFalse(['message' => $validator->errors()->first(), 'data' => $validator->errors()->getMessages()], 400);

		[$step, $response] = $this->editStep($candidate, $cost, $row);
		if ($response) return $response;

		$nik = $this->nik($request);
		$jumlah = (float) $request->input('jumlah');
		DB::transaction(function () use ($candidate, $cost, $row, $step, $jumlah, $nik) {
			if ($row) {
				$row->update(['jumlah' => $jumlah, 'updated_by' => $nik]);
			} else {
				TrnCandidateCostModel::create([
					'kode_candidate' => $candidate->kode, 'kode_recruitment_cost' => $cost->kode, 'tahapan' => $step, 'tipe' => $cost->tipe,
					'jumlah' => $jumlah, 'created_by' => $nik, 'updated_by' => $nik,
				]);
			}
			CandidateHistory::log($candidate, CandidateAction::CostRecorded, $step, ['from' => null, 'to' => null, 'note' => "{$cost->nama}: " . number_format($jumlah, 0, ',', '.')]);
		});

		return $this->jsonTrue(['message' => 'Recruitment cost saved.']);
	}

	/** DELETE /candidates/{kode}/costs/{item} — clears the amount; a required item then blocks Pass again. */
	public function destroy(Request $request, TrnCandidateModel $candidate, string $item): mixed
	{
		$row = TrnCandidateCostModel::where('kode_candidate', $candidate->kode)->where('kode_recruitment_cost', $item)->first();
		if (!$row) return $this->jsonFalse('This candidate has no amount for this item.', 404);
		if ($row->item) {
			[, $response] = $this->editStep($candidate, $row->item, $row);
		} else {
			$response = $this->notEditable($candidate, $row->tahapan);
		}
		if ($response) return $response;

		DB::transaction(function () use ($candidate, $row) {
			$name = $row->item?->nama ?? $row->kode_recruitment_cost;
			$step = $row->tahapan;
			$row->delete();
			CandidateHistory::log($candidate, CandidateAction::CostRecorded, $step, ['from' => null, 'to' => null, 'note' => "$name: cleared"]);
		});

		return $this->jsonTrue(['message' => 'Recruitment cost cleared.']);
	}

	/**
	 * The step an amount is changed under, and why it cannot change ([step, null] or [step, response]): the step it was recorded
	 * under (else the item's), or onboarding for an MCU cost once the MCU step is closed (UAT 2026-11-30: the bill comes later).
	 *
	 * @return array{0: RecruitmentStep, 1: mixed}
	 */
	private function editStep(TrnCandidateModel $candidate, \App\Recruitment\Models\MstRecruitmentCostModel $cost, ?\App\Recruitment\Models\TrnCandidateCostModel $row): array
	{
		$step = $row?->tahapan ?? $cost->input_proses;
		$response = $this->notEditable($candidate, $step);
		if ($response && CandidateCosts::alsoOnOnboarding($cost) && $candidate->steps()->where('tahapan', RecruitmentStep::Onboarding->value)->exists()) {
			// on onboarding the onboarding rules answer (e.g. costs already submitted: reopen first)
			return [RecruitmentStep::Onboarding, $this->notEditable($candidate, RecruitmentStep::Onboarding)];
		}

		return [$step, $response];
	}

	/** Why the amounts of this step cannot change now, or null. */
	private function notEditable(TrnCandidateModel $candidate, RecruitmentStep $step): mixed
	{
		if (!$candidate->isInProcess()) return $this->jsonFalse("A candidate who is {$candidate->status_rekrutmen->value} can no longer change.", 409);
		if ($response = $this->stepNotOpen($candidate, $step)) return $response;
		if ($candidate->stepProgress($step)['progress'] === StepProgress::Passed) {
			return $this->jsonFalse("The {$step->value} step has already passed, so its costs can no longer change.", 409);
		}
		// the onboarding costs are handed to payroll with Submit Cost: Reopen Cost first
		if ($step === RecruitmentStep::Onboarding && $candidate->onboardings()->whereNotNull('cost_submitted_at')
			->whereIn('status', [OnboardingStatus::Draft->value, OnboardingStatus::Posted->value])->exists()) {
			return $this->jsonFalse('The onboarding costs are submitted: reopen them first.', 409);
		}

		return null;
	}
}
