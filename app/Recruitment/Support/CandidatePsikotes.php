<?php

namespace App\Recruitment\Support;

use App\Recruitment\Models\PesertaPsikotesModel;
use App\Recruitment\Models\PsikotesSesiModel;
use App\Recruitment\Models\TrnCandidateModel;
use App\Recruitment\Models\TrnCandidatePsikotesModel;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A candidate's psikotes (the user's call, 2026-10-29): the account is the person's (by email), the candidate's Psychotest step uses
 * one attempt (trn_candidate_psikotes): one made for it, or the email's latest attempt from another PTK / batch. The attempts of
 * the email are its psikotes history, each with where it was taken (PTK / batch), when, and who ran it (PIC).
 */
class CandidatePsikotes
{
	/** The psikotes account of the candidate's email, or null. */
	public static function account(TrnCandidateModel $candidate): ?PesertaPsikotesModel
	{
		return $candidate->email ? PesertaPsikotesModel::where('email', $candidate->email)->first() : null;
	}

	/** The attempt the candidate's Psychotest step uses, or null. */
	public static function attempt(TrnCandidateModel $candidate): ?PsikotesSesiModel
	{
		return TrnCandidatePsikotesModel::find($candidate->kode)?->sesi;
	}

	/** The attempt the step uses is one made for this candidate (not used from another PTK / batch). */
	public static function own(PsikotesSesiModel $sesi, TrnCandidateModel $candidate): bool
	{
		return $sesi->kode_candidate === $candidate->kode;
	}

	/** The step uses $sesi from now on. */
	public static function choose(TrnCandidateModel $candidate, PsikotesSesiModel $sesi, ?string $nik): void
	{
		$row = TrnCandidatePsikotesModel::find($candidate->kode) ?? new TrnCandidatePsikotesModel(['kode_candidate' => $candidate->kode, 'created_by' => $nik]);
		$previous = $row->exists && (int) $row->id_sesi !== (int) $sesi->id ? $row->id_sesi : $row->id_sesi_sebelumnya;
		$row->fill([
			'id_sesi' => $sesi->id, 'id_sesi_sebelumnya' => $previous, 'digunakan_ulang' => !self::own($sesi, $candidate), 'updated_by' => $nik,
		])->save();
	}

	/**
	 * The attempts as the HR screen shows them, newest first: {id, ke, source: ptk|batch, kode_candidate, kode_ptk, position, batch,
	 * tests, progress, complete, running, tanggal_awal, tanggal_akhir, tested_at, pic, created_at, latest, used, own}.
	 *
	 * @param Collection<PsikotesSesiModel> $attempts
	 */
	public static function present(Collection $attempts, TrnCandidateModel $candidate, ?PsikotesSesiModel $used = null): array
	{
		if ($attempts->isEmpty()) return [];
		$attempts = (new \Illuminate\Database\Eloquent\Collection($attempts->all()))->loadMissing('batch');
		$latestKe = PsikotesSesiModel::where('id_peserta', $attempts->first()->id_peserta)->max('ke');
		$lowongan = TalentRequest::lowongan($attempts->pluck('kode_ptk')->all());
		$names = DB::table(resolve('db_prefix') . resolve('db_hr_master') . 'mst_biodata')
			->whereIn('nik', $attempts->pluck('created_by')->filter()->unique()->values())->pluck('nama', 'nik');

		return $attempts->sortByDesc('ke')->values()->map(function (PsikotesSesiModel $sesi) use ($candidate, $used, $latestKe, $lowongan, $names) {
			$progress = $sesi->testProgress();
			$ptk = $sesi->kode_ptk ? ($lowongan[$sesi->kode_ptk] ?? null) : null;
			// who ran it: the recruiter who set the attempt up, else the PTK's recruiter (attempts made before this was kept)
			$pic = $sesi->created_by
				? ['nik' => $sesi->created_by, 'nama' => $names[$sesi->created_by] ?? null]
				: $ptk['recruiter'] ?? null;

			return [
				'id' => $sesi->id,
				'ke' => (int) $sesi->ke,
				'source' => $sesi->id_batch_peserta ? 'batch' : 'ptk',
				'kode_candidate' => $sesi->kode_candidate,
				'kode_ptk' => $sesi->kode_ptk,
				'position' => $ptk['posisi']['nama'] ?? null,
				'batch' => $sesi->batch?->nama,
				'tests' => $sesi->givenTests(),
				'progress' => $progress,
				'complete' => $progress && !in_array(false, $progress, true),
				'running' => $sesi->running(),
				'tanggal_awal' => $sesi->start()?->format('Y-m-d H:i:s'),
				'tanggal_akhir' => $sesi->end()?->format('Y-m-d H:i:s'),
				'tested_at' => $sesi->testedAt(),
				'pic' => $pic,
				'created_at' => $sesi->created_at?->format('Y-m-d H:i:s'),
				'latest' => (int) $sesi->ke === (int) $latestKe,
				'used' => $used?->id === $sesi->id,
				'own' => self::own($sesi, $candidate),
			];
		})->all();
	}

	/** One attempt as present() shows it, or null. */
	public static function presentOne(?PsikotesSesiModel $sesi, TrnCandidateModel $candidate, ?PsikotesSesiModel $used = null): ?array
	{
		return $sesi ? self::present(collect([$sesi]), $candidate, $used)[0] : null;
	}

	/** Why a new attempt cannot start now: the latest attempt is still running (its next answers would go to the new one). */
	public static function blockedByRunning(PesertaPsikotesModel $account, TrnCandidateModel $candidate): ?string
	{
		$latest = PsikotesSesiModel::latestOf($account->id);
		if (!$latest || !$latest->running()) return null;

		$until = $latest->end()?->format('d M Y H:i') ?? 'no end';
		if (self::own($latest, $candidate)) {
			return "Attempt {$latest->ke} of this candidate is still running (until $until) and not every test is done. Wait for it to end, or end it earlier with Edit Schedule, before a retest.";
		}
		$where = $latest->id_batch_peserta
			? 'psikotes batch ' . ($latest->batch?->nama ?? $latest->id_batch_peserta)
			: 'PTK ' . ($latest->kode_ptk ?? '-') . ' (candidate ' . ($latest->kode_candidate ?? '-') . ')';
		$pic = self::presentOne($latest, $candidate)['pic']['nama'] ?? null;

		return "This email is taking a psikotes in $where until $until" . ($pic ? ", PIC $pic" : '') . '. A new psikotes can start once it ends or every test is done.';
	}
}
