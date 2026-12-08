<?php

namespace App\Recruitment\Support;

use App\Recruitment\Enums\CandidateAction;
use App\Recruitment\Enums\RecruitmentStep;
use App\Recruitment\Enums\StepProgress;
use App\Recruitment\Models\TrnCandidateHistoryModel;
use App\Recruitment\Models\TrnCandidateModel;
use BackedEnum;

/**
 * Writes the timeline of a candidate (trn_candidate_history). Call log() after the action has been saved and inside the
 * action's own transaction, so a failed action leaves no entry.
 *
 * Who did it: a request under /portal is the candidate, any other request with an HR token is that HR user, and anything
 * without a request (or flagged `system`) is the system. dari / ke: for a step, `ke` is the step's progress now and `dari`
 * the `ke` of the last entry of that step (every change is logged, so that is the progress before; empty when unknown);
 * for a candidate-level action the caller passes `from` and `to`.
 */
class CandidateHistory
{
	/**
	 * @param array{note?: ?string, reason?: ?string, reference?: ?int, from?: BackedEnum|string|null, to?: BackedEnum|string|null, system?: bool, quiet?: bool} $options
	 *        note: free text; reason: mst_alasan.kode; reference: id of the interview, test, MCU, document administration,
	 *        offering or proposal; from/to: set by the caller for a candidate-level action; system: force the system as actor;
	 *        quiet: never email the candidate for this entry (e.g. an offering opened after a phone call)
	 */
	public static function log(TrnCandidateModel $candidate, CandidateAction $aksi, ?RecruitmentStep $step = null, array $options = []): void
	{
		[$tipe, $nik] = self::actor($options['system'] ?? false);

		if ($step !== null && !array_key_exists('to', $options)) {
			$ke = $candidate->stepProgress($step)['progress']->value;
			$dari = self::lastKnown($candidate->kode, $step);
			// a step that has not started is not a change from "unknown"
			if ($dari === null && $ke === StepProgress::NotStarted->value) $dari = $ke;
		} else {
			$dari = self::value($options['from'] ?? null);
			$ke = self::value($options['to'] ?? null);
		}
		if ($dari === $ke) $dari = $ke = null;

		$entry = TrnCandidateHistoryModel::create([
			'kode_candidate' => $candidate->kode,
			'aksi' => $aksi,
			'tahapan' => $step?->value,
			'dari' => $dari,
			'ke' => $ke,
			'pelaku_tipe' => $tipe,
			'nik' => $nik,
			'kode_alasan' => $options['reason'] ?? null,
			'catatan' => $options['note'] ?? null,
			'id_referensi' => $options['reference'] ?? null,
			'created_at' => now(resolve('app_timezone')),
		]);

		// the events that email the candidate send it once the action is saved
		if (empty($options['quiet'])) CandidateEmails::afterLog($candidate, $entry);
	}

	/** The `ke` of the newest entry of this step that recorded a status, or null when there is none. */
	private static function lastKnown(string $kodeCandidate, RecruitmentStep $step): ?string
	{
		return TrnCandidateHistoryModel::where('kode_candidate', $kodeCandidate)
			->where('tahapan', $step->value)
			->whereNotNull('ke')
			->orderByDesc('id')
			->value('ke');
	}

	/** @return array{0: string, 1: ?string} [pelaku_tipe, nik] */
	private static function actor(bool $system): array
	{
		$request = request();
		if ($system || !$request || !$request->route()) return ['system', null];
		if ($request->is('api/portal/*')) return ['candidate', null];
		// a PTK user deciding a screening approval from MSS (through api-employee-self-service; InternalKey set the nik)
		if ($request->is('api/internal/*')) return ['user', $request->attributes->get('nik')];

		return ['hr', $request->attributes->get('nik')];
	}

	private static function value(BackedEnum|string|null $value): ?string
	{
		return $value instanceof BackedEnum ? (string) $value->value : $value;
	}
}
