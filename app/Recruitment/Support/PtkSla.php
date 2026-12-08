<?php

namespace App\Recruitment\Support;

use Illuminate\Support\Facades\DB;

/**
 * The SLA clock of PTKs for the lists (recruitment redesign 2026-11-29), the same rule as the dashboard's PTKs at risk
 * (RecruitmentInsights::ptkRisk): working days of the location from the last approval to the first Offering Pass (else today),
 * against the location's SLA (mst_recruitment_sla). status: on_track, at_risk (75% used), overdue, offer_passed,
 * offer_passed_late. PTKs without every approval have no clock (null).
 */
class PtkSla
{
	/**
	 * @param iterable<object> $ptks rows of TalentRequest::select() (kode, status, lokasi_kode)
	 * @return array<string, ?array{days: int, sla: int, remaining: int, status: string, approved_at: string}>
	 */
	public static function of(iterable $ptks): array
	{
		$rows = collect($ptks);
		$kodes = $rows->pluck('kode')->all();
		if (!$kodes) return [];

		$approvedAt = DB::table(TalentRequest::table() . '_approver')->whereIn('kode_talent_request', $kodes)
			->groupBy('kode_talent_request')->selectRaw('kode_talent_request AS kode, MAX(approved_at) AS at')->pluck('at', 'kode');
		$passes = RecruitmentDashboard::offeringPasses($kodes);
		$today = now(resolve('app_timezone'))->toDateString();

		return $rows->mapWithKeys(function ($p) use ($approvedAt, $passes, $today) {
			$approved = $approvedAt[$p->kode] ?? null;
			if ($approved === null || in_array($p->status, ['waiting_approval', 'rejected', 'rejected_od'], true)) return [$p->kode => null];

			$passed = $passes[$p->kode] ?? null;
			$days = WorkingDays::between(substr($approved, 0, 10), $passed ? substr($passed, 0, 10) : $today, $p->lokasi_kode);
			$sla = RecruitmentDashboard::slaOf($p->lokasi_kode);
			$status = match (true) {
				$passed !== null => $days <= $sla ? 'offer_passed' : 'offer_passed_late',
				$days > $sla => 'overdue',
				$days >= $sla * RecruitmentInsights::AT_RISK_SHARE => 'at_risk',
				default => 'on_track',
			};

			return [$p->kode => ['days' => $days, 'sla' => $sla, 'remaining' => $sla - $days, 'status' => $status, 'approved_at' => substr($approved, 0, 10)]];
		})->all();
	}
}
