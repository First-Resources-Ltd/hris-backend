<?php

namespace App\Recruitment\Support;

use App\Recruitment\Enums\CandidateAction;
use App\Recruitment\Enums\CandidateStatus;
use App\Recruitment\Enums\RecruitmentStatus;
use App\Recruitment\Models\TrnCandidateModel;
use App\Recruitment\Models\TrnTalentPoolModel;

/**
 * Puts a candidate in the candidate (talent) pool. Since UAT 2026-11-27 this happens from the Fail of any step (screening,
 * interview, technical test, psychotest, offering, MCU, document administration, onboarding): HR picks "Release to
 * Candidate Pool" or "Blacklist" (one of the two, or neither) with the fail's reason and notes. The old ⋮ Release menu
 * is gone from the web; POST /candidates/{kode}/release still works through here.
 */
class CandidatePool
{
	public const RELEASE = 'release';
	public const BLACKLIST = 'blacklist';
	public const CHOICES = [self::RELEASE, self::BLACKLIST];

	/**
	 * Call inside the transaction, after the fail is saved. The candidate becomes released (failed if they were still in
	 * process); a pool row is created with the PTK's position and organisation (blacklisted already when the person was);
	 * with $blacklist every pool row of the person is blacklisted. Null when the candidate was released before.
	 */
	public static function release(TrnCandidateModel $candidate, ?string $kodeAlasan, ?string $catatan, bool $blacklist, ?string $nik,
		?string $namaJabatan = null, ?string $namaOrganisasi = null): ?TrnTalentPoolModel
	{
		$candidate->refresh();
		if ($candidate->status === CandidateStatus::Released) return null;

		$previousStage = $candidate->status;
		$previousSummary = $candidate->status_rekrutmen;
		$candidate->update([
			'status' => CandidateStatus::Released,
			'status_rekrutmen' => $candidate->isInProcess() ? RecruitmentStatus::Failed : $candidate->status_rekrutmen,
			'updated_by' => $nik,
		]);
		CandidateHistory::log($candidate, CandidateAction::Released, null, ['from' => $previousStage, 'to' => CandidateStatus::Released, 'reason' => $kodeAlasan, 'note' => $catatan]);
		if ($previousSummary !== $candidate->status_rekrutmen) {
			// releasing a candidate in process fails them: the summary changed as a consequence, so it is the system's entry
			CandidateHistory::log($candidate, CandidateAction::StatusChanged, null, ['system' => true, 'from' => $previousSummary, 'to' => $candidate->status_rekrutmen]);
		}

		// the KTP number + birth date the candidate's detail row holds (only when both are there), so the person is
		// still recognised after changing email
		$detail = $candidate->detail;
		$noIdentitas = TrnTalentPoolModel::normaliseIdentity($detail?->no_identitas);
		$tanggalLahir = $detail?->tanggal_lahir?->format('Y-m-d');
		if ($noIdentitas === null || $tanggalLahir === null) $noIdentitas = $tanggalLahir = null;

		// the PTK's position and department (the columns are required; '-' when the candidate has no PTK)
		$vacancy = $candidate->kode_talent_request ? (TalentRequest::lowongan([$candidate->kode_talent_request])[$candidate->kode_talent_request] ?? []) : [];
		$namaJabatan = filled($namaJabatan) ? $namaJabatan : ($vacancy['posisi']['nama'] ?? null);
		$namaOrganisasi = filled($namaOrganisasi) ? $namaOrganisasi : ($vacancy['department']['nama'] ?? null);

		$talentPool = TrnTalentPoolModel::createForEmail([
			'nama_jabatan_ptk' => mb_substr($namaJabatan ?: '-', 0, 100),
			'nama_organisasi_ptk' => mb_substr($namaOrganisasi ?: '-', 0, 100),
			'talent_request_id' => $candidate->kode_talent_request,
			'nama' => $candidate->fullName(),
			'email' => $candidate->email,
			'no_hp' => $candidate->no_hp,
			'no_identitas' => $noIdentitas,
			'tanggal_lahir' => $tanggalLahir,
			'kode_alasan' => $kodeAlasan,
			'catatan' => $catatan === null ? null : mb_substr($catatan, 0, 1000),
			'is_manual_input' => false,
			'active' => true,
			'created_by' => $nik,
			'updated_by' => $nik,
		]);

		if ($blacklist) {
			TrnTalentPoolModel::blacklistPerson($candidate->email, $nik, $noIdentitas, $tanggalLahir);
			CandidateHistory::log($candidate, CandidateAction::Blacklisted, null, ['reason' => $kodeAlasan]);
		}

		return $talentPool;
	}

	/**
	 * The fail's `pool` choice: null (fail only), release, or blacklist. A release to the pool keeps its own reason (a `pool`
	 * reason, UAT 2026-11-30) and notes on the pool row; the fail's reason stays on the step and in the history.
	 */
	public static function fromChoice(?string $choice, TrnCandidateModel $candidate, ?string $kodeAlasan, ?string $catatan, ?string $nik,
		?string $kodeAlasanPool = null, ?string $catatanPool = null): ?TrnTalentPoolModel
	{
		if (!in_array($choice, self::CHOICES, true)) return null;
		$pool = $choice === self::RELEASE && filled($kodeAlasanPool);

		return self::release($candidate, $pool ? $kodeAlasanPool : $kodeAlasan, $pool ? ($catatanPool ?? $catatan) : $catatan, $choice === self::BLACKLIST, $nik);
	}

	/** Message suffix for the response. */
	public static function message(?string $choice): string
	{
		return match ($choice) {
			self::RELEASE => ' Moved to the candidate pool.',
			self::BLACKLIST => ' Blacklisted.',
			default => '',
		};
	}
}
