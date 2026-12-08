<?php

namespace App\Recruitment\Support;

use App\Recruitment\Enums\RecruitmentStep;
use App\Recruitment\Models\MstRecruitmentCostModel;
use App\Recruitment\Models\TrnCandidateCostModel;
use App\Recruitment\Models\TrnCandidateModel;

/**
 * The recruitment costs of a candidate (spec 2026-11-05-recruitment-cost-design.md). An active item shows on the step the master
 * assigns it to, when that step is in the candidate's process. An amount already recorded always shows on the step it was
 * recorded under, even after the master moved or deactivated the item.
 */
class CandidateCosts
{
	/**
	 * Items of these steps also show on onboarding, prefilled with the amount recorded and still editable there (UAT 2026-11-30:
	 * the MCU bill often comes after the MCU). Their required check moves to onboarding (Submit Cost) instead of the step's Pass.
	 */
	public const LATER_ON_ONBOARDING = [RecruitmentStep::Mcu];

	/** Whether an item's amount may also be entered on onboarding (an MCU cost). */
	public static function alsoOnOnboarding(MstRecruitmentCostModel $item): bool
	{
		return in_array($item->input_proses, self::LATER_ON_ONBOARDING, true);
	}

	/** @return array<int, array{kode: string, nama: string, tipe: string, is_wajib: bool, tahapan: string, jumlah: ?float, updated_at: ?string}> */
	public static function forCandidate(TrnCandidateModel $candidate): array
	{
		/** @var string[] $steps */
		$steps = $candidate->steps()->get()->map(fn($row) => $row->tahapan->value)->all();
		$recorded = TrnCandidateCostModel::where('kode_candidate', $candidate->kode)->get()->keyBy('kode_recruitment_cost');
		$items = MstRecruitmentCostModel::query()
			->where(fn($q) => $q->where(fn($q) => $q->where('aktif', true)->whereIn('input_proses', $steps))
				->orWhereIn('kode', $recorded->keys()->all()))
			->orderBy('kode')->get();

		$onboarding = in_array(RecruitmentStep::Onboarding->value, $steps, true);

		return $items->map(function (MstRecruitmentCostModel $item) use ($recorded, $onboarding) {
			/** @var ?TrnCandidateCostModel $row */
			$row = $recorded->get($item->kode);

			return [
				'kode' => $item->kode,
				'nama' => $item->nama,
				'tipe' => ($row?->tipe ?? $item->tipe)->value,
				'is_wajib' => $item->is_wajib,
				'tahapan' => ($row?->tahapan ?? $item->input_proses)->value,
				'jumlah' => $row?->jumlah,
				// also shown (and editable) on these steps: an MCU cost on onboarding
				'juga_di' => $onboarding && self::alsoOnOnboarding($item) ? [RecruitmentStep::Onboarding->value] : [],
				'updated_at' => $row?->updated_at?->format('Y-m-d H:i:s'),
			];
		})->values()->all();
	}

	/**
	 * Names of the required items of this step without an amount. A required MCU cost does not hold the MCU step up (its bill may
	 * come later): it is required on onboarding instead, when the candidate's process has onboarding.
	 */
	public static function missing(TrnCandidateModel $candidate, RecruitmentStep $step): array
	{
		$recorded = TrnCandidateCostModel::where('kode_candidate', $candidate->kode)->pluck('kode_recruitment_cost')->all();
		$later = array_map(fn(RecruitmentStep $s) => $s->value, self::LATER_ON_ONBOARDING);
		$hasOnboarding = $candidate->steps()->where('tahapan', RecruitmentStep::Onboarding->value)->exists();
		if (in_array($step->value, $later, true) && $hasOnboarding) return [];
		$steps = $step === RecruitmentStep::Onboarding ? [$step->value, ...$later] : [$step->value];

		return MstRecruitmentCostModel::where('aktif', true)->where('is_wajib', true)->whereIn('input_proses', $steps)
			->whereNotIn('kode', $recorded)->orderBy('kode')->pluck('nama')->all();
	}
}
