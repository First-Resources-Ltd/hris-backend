<?php

namespace App\Recruitment\Support;

use App\Recruitment\Enums\CandidateAction;
use App\Recruitment\Enums\CandidateSource;
use App\Recruitment\Enums\CandidateStatus;
use App\Recruitment\Enums\DocumentAdministrationStatus;
use App\Recruitment\Enums\OnboardingStatus;
use App\Recruitment\Enums\RecruitmentStatus;
use App\Recruitment\Enums\RecruitmentStep;
use App\Recruitment\Enums\StepProgress;
use App\Recruitment\Models\TrnAppliedCandidateModel;
use App\Recruitment\Models\TrnCandidateAccountModel;
use App\Recruitment\Models\TrnCandidateHistoryModel;
use App\Recruitment\Models\TrnCandidateModel;
use App\Recruitment\Models\TrnTalentPoolModel;
use Illuminate\Support\Carbon;

/**
 * Process of a candidate pool row (UAT 2026-11-27): the recruiter picks a PTK and the person goes into Recruitment Process.
 * - A released candidate (failed with Release to Candidate Pool) back to the same PTK continues: the same candidate is in
 *   process again and the step they failed at opens again, the steps passed before stay passed.
 * - Any other PTK, an applicant saved to the pool from Shortlisted, or a row entered by hand starts from screening: a new
 *   applicant for that PTK (the earlier application's data, or the row's) picked into a new candidate.
 * The pool row leaves the pool (inactive).
 */
class PoolProcess
{
	public const RELEASED = 'released';
	public const APPLICANT = 'applicant';
	public const MANUAL = 'manual';

	/** Where the row came from: the fail of a candidate, an applicant saved from Shortlisted, or HR's manual input. */
	public static function source(TrnTalentPoolModel $row): string
	{
		if ($row->applicant()->exists()) return self::APPLICANT;
		if (!$row->is_manual_input && self::releasedCandidate($row)) return self::RELEASED;

		return self::MANUAL;
	}

	/** The released candidate behind a row made by a fail: the row's email and PTK, the latest one released. */
	public static function releasedCandidate(TrnTalentPoolModel $row): ?TrnCandidateModel
	{
		if ($row->is_manual_input || !$row->talent_request_id) return null;

		return TrnCandidateModel::where('kode_talent_request', $row->talent_request_id)
			->whereRaw('LOWER(TRIM(email)) = ?', [TrnTalentPoolModel::normaliseEmail((string) $row->email)])
			->where('status', CandidateStatus::Released->value)
			->orderByDesc('created_at')
			->first();
	}

	/**
	 * Puts a released candidate back in process for their own PTK. Call inside a transaction. The candidate stage goes back to
	 * the one before the release; each failed step opens again (HR's Pass / Fail cleared, a failed document request open again,
	 * a failed onboarding cancelled so a new draft opens). Returns the names of the reopened steps.
	 */
	public static function continue(TrnCandidateModel $candidate, ?string $nik): array
	{
		$failed = array_values(array_filter($candidate->stepsWithProgress(), fn($s) => $s['progress'] === StepProgress::Failed));
		$reopened = [];
		foreach ($failed as $step) {
			$tahapan = $step['tahapan'] instanceof RecruitmentStep ? $step['tahapan'] : RecruitmentStep::from($step['tahapan']);
			$reopened[] = $tahapan->value;
			$candidate->steps()->where('tahapan', $tahapan->value)->update([
				'hasil' => null, 'kode_alasan' => null, 'catatan' => null, 'diputuskan_by' => null, 'diputuskan_at' => null, 'updated_by' => $nik,
			]);
			if ($tahapan === RecruitmentStep::DocumentAdministration) {
				$latest = $candidate->latestDocumentAdministration();
				if ($latest?->status === DocumentAdministrationStatus::Failed) {
					$latest->update(['status' => DocumentAdministrationStatus::Open, 'closed_at' => null, 'updated_by' => $nik]);
				}
			}
			if ($tahapan === RecruitmentStep::Onboarding) {
				$latest = $candidate->latestOnboarding();
				if ($latest?->status === OnboardingStatus::Failed) $latest->update(['status' => OnboardingStatus::Cancelled, 'updated_by' => $nik]);
			}
		}

		// the stage before the release (the release's history entry); reviewed by HR when it is not known
		$before = TrnCandidateHistoryModel::where('kode_candidate', $candidate->kode)->where('aksi', CandidateAction::Released->value)
			->orderByDesc('id')->value('dari');
		$status = CandidateStatus::tryFrom((string) $before);
		if (!$status || $status === CandidateStatus::Released) $status = CandidateStatus::ReviewedByHr;

		$previous = $candidate->status_rekrutmen;
		$candidate->update(['status' => $status, 'status_rekrutmen' => RecruitmentStatus::InProcess, 'updated_by' => $nik]);
		CandidateHistory::log($candidate, CandidateAction::ReturnedFromPool, null, [
			'from' => $previous, 'to' => RecruitmentStatus::InProcess,
			'note' => $reopened ? 'Reopened: ' . implode(', ', $reopened) : null,
		]);
		$candidate->recalculateRecruitmentStatus($nik);

		return $reopened;
	}

	/**
	 * A new applicant for $ptk, entered by HR, from the earlier application of the person ($from: the released candidate's or
	 * the saved applicant's) or else from the pool row and $extra (domicile, phone, source picked in the Process dialog).
	 */
	public static function newApplicant(TrnTalentPoolModel $row, string $ptk, ?TrnAppliedCandidateModel $from, array $extra, ?string $nik): TrnAppliedCandidateModel
	{
		$data = $from ? $from->only([
			'kode_sumber_kandidat', 'nama_depan', 'nama_belakang', 'no_hp', 'email', 'tanggal_lahir', 'kode_domisili',
			'is_fresh_graduate', 'pendidikan_terakhir', 'tahun_pengalaman', 'posisi_pengalaman', 'perusahaan_terakhir', 'kode_posisi', 'cv_url',
		]) : [
			// a manual entry typed with the full profile (UAT 2026-11-30) brings it; an older one only its name and contact
			'nama_depan' => mb_substr((string) ($row->nama_depan ?: $row->nama), 0, 100),
			'nama_belakang' => $row->nama_depan ? $row->nama_belakang : null,
			'email' => $row->email,
			'no_hp' => $row->no_hp,
			'tanggal_lahir' => $row->tanggal_lahir ? Carbon::parse($row->tanggal_lahir)->format('Y-m-d') : null,
			...array_filter($row->only(['kode_domisili', 'kode_sumber_kandidat', 'pendidikan_terakhir', 'is_fresh_graduate',
				'tahun_pengalaman', 'kode_posisi', 'posisi_pengalaman', 'perusahaan_terakhir', 'cv_url']), fn($v) => $v !== null),
		];
		foreach (['kode_domisili', 'no_hp', 'kode_sumber_kandidat'] as $key) {
			if (filled($extra[$key] ?? null)) $data[$key] = $extra[$key];
		}

		return TrnAppliedCandidateModel::createWithKode([
			...$data,
			'kode_talent_request' => $ptk,
			'created_by' => $nik,
			'updated_by' => $nik,
		]);
	}

	/** The profile the person filled in the portal for the earlier candidate (detail, family, training, work, references). */
	public static function copyProfile(TrnCandidateModel $from, TrnCandidateModel $to): void
	{
		if ($detail = $from->detail) {
			$copy = $detail->replicate();
			$copy->kode_candidate = $to->kode;
			$copy->save();
		}
		foreach (['families', 'trainings', 'jobExperiences', 'references'] as $relation) {
			foreach ($from->$relation as $item) {
				$copy = $item->replicate();
				$copy->kode_candidate = $to->kode;
				$copy->save();
			}
		}
	}

	/**
	 * The person's Portal 2 login: an account of the email that already exists now points at this candidate (password kept);
	 * without one it is created only when HR asked ($create), else HR completes the forms and documents. Returns
	 * [status: linked|created|none, account?: the issued login].
	 */
	public static function account(TrnCandidateModel $candidate, bool $create, ?string $nik): array
	{
		$email = TrnCandidateAccountModel::normalizeEmail((string) $candidate->email);
		if ($email === '') return ['status' => 'none'];

		$existing = TrnCandidateAccountModel::where('email', $email)->first();
		if ($existing) {
			$now = now(resolve('app_timezone'));
			$existing->update([
				'kode_candidate' => $candidate->kode,
				'delete_at' => null,
				'expired_at' => $existing->expired_at?->gt($now) ? $existing->expired_at : $now->copy()->addDays(config('recruitment.account_days')),
				'updated_by' => $nik,
			]);

			return ['status' => 'linked'];
		}
		if (!$create) return ['status' => 'none'];

		$issued = CandidateAccounts::issue($candidate, $nik);

		return ['status' => 'created', 'account' => [
			'email' => $issued['account']->email,
			'password' => $issued['password'],
			'expired_at' => $issued['account']->expired_at->format('Y-m-d H:i:s'),
			'email_status' => $issued['email_status'],
		]];
	}

	/** The candidate source to keep on a new candidate made from a released one (their earlier source). */
	public static function sourceOf(?TrnCandidateModel $candidate): ?CandidateSource
	{
		return $candidate ? CandidateSource::tryFrom((string) ($candidate->sumber?->value ?? $candidate->sumber)) : null;
	}
}
