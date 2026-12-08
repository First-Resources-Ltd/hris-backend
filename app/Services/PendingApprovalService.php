<?php

namespace App\Services;

use App\Models\BiodataModel;
use App\Models\TrnAttendanceModel;
use App\Models\TrnCutiModel;
use App\Models\TrnDinasCancellationModel;
use App\Models\TrnDinasModel;
use App\Models\TrnDinasNewModel;
use App\Models\TrnIzinModel;
use App\Models\TrnMedicalModel;

/**
 * How many requests are waiting on each approver right now, for the daily reminder. It asks the same questions as the
 * approval inbox (GeneralController::get_trn_approval): the model scopes pendingSuperior() / pendingFinal(), and the dinas
 * rules of that method. The HR stage is not included (phase 2 of docs/superpowers/specs/2026-11-10-pending-approval-reminder-design.md).
 *
 * A request is counted once per approver, even if it is pending in two stages for the same person.
 * Resigned approvers are left out.
 */
class PendingApprovalService
{
	/**
	 * @return array<string, int> approver NIK => number of requests waiting on them, only approvers with at least one.
	 *                            A numeric NIK comes back as an int key: cast with (string) before using it.
	 */
	public function counts(): array
	{
		$requests = $this->superior_stage_requests();
		$direct = array_merge($this->final_leave_requests(), $this->dinas_requests());

		$requesters = array_values(array_unique(array_column($requests, 'nik')));
		$counts = self::tally($requests, $this->superiors_of($requesters), $direct);

		// PHP turns numeric string keys into ints; cast back so a NIK with leading zeros is never compared as a number
		$active = array_flip($this->active_niks(array_map('strval', array_keys($counts))));

		return array_intersect_key($counts, $active);
	}

	/**
	 * The grouping rule, with no database: who is reminded about what.
	 *
	 * @param array<int, array{type: string, id: string, nik: string}> $requests waiting on the requester's superiors
	 * @param array<string, array<int, string>> $superiors_of requester NIK => NIKs of nik_superior_01 / _02
	 * @param array<int, array{type: string, id: string, approver: string}> $direct requests whose approver is already known
	 * @return array<string, int> approver NIK => count, sorted by NIK
	 */
	public static function tally(array $requests, array $superiors_of, array $direct): array
	{
		/** @var array<string, array<string, true>> $seen approver => request key => true */
		$seen = [];

		foreach ($requests as $request) {
			foreach ($superiors_of[$request['nik']] ?? [] as $approver) {
				// Empty superior fields, and a requester who is their own superior, are skipped
				if ($approver === '' || $approver === $request['nik']) continue;
				$seen[$approver][$request['type'] . ':' . $request['id']] = true;
			}
		}

		foreach ($direct as $request) {
			if ($request['approver'] === '') continue;
			$seen[$request['approver']][$request['type'] . ':' . $request['id']] = true;
		}

		$counts = array_map('count', $seen);
		ksort($counts);

		return $counts;
	}

	/**
	 * Cuti, izin, legacy dinas, medical and attendance still undecided by the superior.
	 *
	 * @return array<int, array{type: string, id: string, nik: string}>
	 */
	private function superior_stage_requests(): array
	{
		$sources = [
			'cuti' => TrnCutiModel::class,
			'izin' => TrnIzinModel::class,
			'dinas' => TrnDinasModel::class,
			'medical' => TrnMedicalModel::class,
			'attendance' => TrnAttendanceModel::class,
		];

		$requests = [];
		foreach ($sources as $type => $model) {
			foreach ($model::query()->pendingSuperior()->get(['id', 'nik']) as $row) {
				$requests[] = ['type' => $type, 'id' => (string)$row->id, 'nik' => (string)$row->nik];
			}
		}

		return $requests;
	}

	/**
	 * Cuti with unpaid days that the superior approved and that now wait on the final approver.
	 *
	 * @return array<int, array{type: string, id: string, approver: string}>
	 */
	private function final_leave_requests(): array
	{
		$saldo = app(LeaveSaldoService::class);
		/** @var array<string, string> $approver_of requester NIK => final approver NIK ('' when not set up) */
		$approver_of = [];

		$requests = [];
		foreach (TrnCutiModel::query()->pendingFinal()->get() as $row) {
			// A request to cancel an approved leave is decided by the superior, not by the final approver
			if (LeaveSaldoService::cancelPending($row)) continue;

			$nik = (string)$row->nik;
			$approver_of[$nik] ??= (string)$saldo->potongGajiApprover($nik);
			$requests[] = ['type' => 'cuti', 'id' => (string)$row->id, 'approver' => $approver_of[$nik]];
		}

		return $requests;
	}

	/**
	 * Dinas of the new flow waiting on the stored approver, and pending dinas cancellations (same rules as the inbox).
	 *
	 * @return array<int, array{type: string, id: string, approver: string}>
	 */
	private function dinas_requests(): array
	{
		$requests = [];

		foreach (TrnDinasNewModel::whereStatus(TrnDinasNewModel::STATUS_PENDING_SUPERIOR)->with('pending_cancellation')->get(['id', 'approver_nik']) as $trip) {
			// A trip with a cancellation request in progress is decided through the cancellation instead
			if ($trip->pending_cancellation) continue;
			$requests[] = ['type' => 'dinas_request', 'id' => (string)$trip->id, 'approver' => (string)$trip->approver_nik];
		}

		foreach (TrnDinasCancellationModel::where('status', 'pending')->get(['id', 'approver_nik']) as $cancellation) {
			$requests[] = ['type' => 'dinas_cancellation', 'id' => (string)$cancellation->id, 'approver' => (string)$cancellation->approver_nik];
		}

		return $requests;
	}

	/**
	 * @param array<int, string> $requesters
	 * @return array<string, array<int, string>> requester NIK => NIKs of nik_superior_01 and nik_superior_02
	 */
	private function superiors_of(array $requesters): array
	{
		$superiors = [];
		foreach (array_chunk($requesters, 1000) as $chunk) {
			foreach (BiodataModel::whereIn('nik', $chunk)->get(['nik', 'nik_superior_01', 'nik_superior_02']) as $row) {
				$superiors[(string)$row->nik] = [(string)$row->nik_superior_01, (string)$row->nik_superior_02];
			}
		}

		return $superiors;
	}

	/**
	 * Of [niks], the ones not resigned (same rule as NotificationService's recipients).
	 *
	 * @param array<int, string> $niks
	 * @return array<int, string>
	 */
	private function active_niks(array $niks): array
	{
		$active = [];
		foreach (array_chunk($niks, 1000) as $chunk) {
			$rows = BiodataModel::whereIn('nik', $chunk)
				->where(fn($q) => $q->whereNull('tanggal_resign')->orWhere('tanggal_resign', '0000-00-00')->orWhere('tanggal_resign', '>=', date('Y-m-d')))
				->pluck('nik');
			foreach ($rows as $nik) $active[] = (string)$nik;
		}

		return $active;
	}
}
