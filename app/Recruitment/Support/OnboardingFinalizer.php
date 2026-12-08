<?php

namespace App\Recruitment\Support;

use App\Recruitment\Enums\CandidateAction;
use App\Recruitment\Enums\OnboardingStatus;
use App\Recruitment\Enums\RecruitmentStatus;
use App\Recruitment\Enums\RecruitmentStep;
use App\Recruitment\Models\TrnCandidateModel;
use App\Recruitment\Models\TrnOnboardingModel;
use App\Recruitment\Models\TrnTalentRequestHistoryModel;
use App\Recruitment\Models\TrnTalentRequestModel;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;

/**
 * What an accepted onboarding goes through after Accept: its contract letter, the closing of its PTK and the send to api-hris.
 * Used by the single endpoints of OnboardingController and by the bulk PKWTT (spec 2026-11-21-onboarding-bulk-pkwtt-design), so
 * both do the same. Nothing here reads the request: the caller passes the user's NIK and bearer token. A failure is returned as
 * `['message', 'code', 'data'?]` (the controller turns it into the answer); each step has its own transaction and HRIS is never
 * called inside one.
 */
class OnboardingFinalizer
{
	/** What the letter cannot be made without. */
	public static function letterMissing(TrnOnboardingModel $onboarding): array
	{
		$proposal = $onboarding->terms();
		$missing = [];
		if (!$onboarding->tanggal_bergabung) $missing[] = 'tanggal_bergabung';
		if (!$proposal?->kode_tipe_karyawan) {
			$missing[] = 'kode_tipe_karyawan';
		} elseif (TrnOnboardingModel::isFixedTerm($proposal->kode_tipe_karyawan) && !$proposal->durasi_kontrak_bulan) {
			$missing[] = 'durasi_kontrak_bulan';
		} elseif (!config('recruitment.pkwtt_notice_days')) {
			$missing[] = 'lama_waktu_resign';
		}
		if (!$onboarding->letterPay()['gaji_pokok']) $missing[] = 'gaji_pokok';

		return $missing;
	}

	/**
	 * Issues the letter, or issues it again (the number is kept unless a new one is sent, the date is renewed and the revision goes
	 * up). A first issue without a number gets a generated one (ContractLetterNumber); the single endpoint always sends one.
	 */
	public static function issueLetter(TrnOnboardingModel $onboarding, ?string $number, ?string $user): void
	{
		// two letters made at once can draw the same number: the unique key refuses the second, which draws again
		for ($attempt = 1; ; $attempt++) {
			try {
				DB::transaction(fn() => self::writeLetter($onboarding, $number, $user));

				return;
			} catch (UniqueConstraintViolationException $e) {
				if ($number !== null || $attempt >= 3) throw $e;
			}
		}
	}

	private static function writeLetter(TrnOnboardingModel $onboarding, ?string $number, ?string $user): void
	{
		$locked = TrnOnboardingModel::whereKey($onboarding->id)->lockForUpdate()->firstOrFail();
		$now = now(resolve('app_timezone'));

		if ($locked->nomor_surat === null) {
			$locked->update(['nomor_surat' => $number ?? ContractLetterNumber::next($locked, (int) $now->year), 'tanggal_surat' => $now->toDateString(), 'revisi_surat' => 0, 'updated_by' => $user]);
			$action = CandidateAction::ContractLetterIssued;
		} else {
			$locked->update(['nomor_surat' => $number ?? $locked->nomor_surat, 'tanggal_surat' => $now->toDateString(), 'revisi_surat' => $locked->revisi_surat + 1, 'updated_by' => $user]);
			$action = CandidateAction::ContractLetterReissued;
		}
		CandidateHistory::log($onboarding->candidate, $action, RecruitmentStep::Onboarding, ['reference' => $onboarding->id, 'note' => $locked->nomor_surat]);
	}

	/** Whether the PTK of the onboarding's candidate is closed already (or it has none). */
	public static function ptkClosed(TrnOnboardingModel $onboarding): bool
	{
		$kode = $onboarding->candidate->kode_talent_request;

		return !$kode || TrnTalentRequestModel::whereKey($kode)->whereNotNull('closed_at')->exists();
	}

	/**
	 * A PTK asks for one person (TalentRequest::HEADCOUNT), so it closes when its candidate is finalized: closed_at set, no longer
	 * active nor advertised, so nobody can apply any more, and its other candidates in process fail (the user's call, 2026-11-05;
	 * each gets the usual "process ended" email). Each change is a row in the PTK history. reopenTalentRequest undoes it.
	 * Call it inside a transaction.
	 */
	public static function closeTalentRequest(TrnCandidateModel $accepted, ?string $nik): void
	{
		$kode = $accepted->kode_talent_request;
		if (!$kode) return;
		$ptk = TrnTalentRequestModel::lockForUpdate()->find($kode);
		if (!$ptk) return;

		$now = now(resolve('app_timezone'));
		$history = ['kode_talent_request' => $kode, 'nik' => $nik, 'created_at' => $now];
		$changes = [];
		foreach (['aktif', 'is_diiklankan'] as $column) {
			if (!(bool) $ptk->$column) continue;
			TrnTalentRequestHistoryModel::create([...$history, 'kolom' => $column, 'dari' => 1, 'ke' => 0]);
			$changes[$column] = false;
		}
		if ($ptk->closed_at === null) {
			TrnTalentRequestHistoryModel::create([...$history, 'kolom' => 'status', 'dari' => TalentRequest::find($kode)->status, 'ke' => 'closed']);
			$changes['closed_at'] = $now;
		}
		if ($changes) $ptk->update([...$changes, 'updated_by' => $nik]);

		$others = TrnCandidateModel::where('kode_talent_request', $kode)->where('kode', '!=', $accepted->kode)
			->where('status_rekrutmen', RecruitmentStatus::InProcess->value)->lockForUpdate()->get();
		foreach ($others as $other) {
			$other->update(['status_rekrutmen' => RecruitmentStatus::Failed, 'updated_by' => $nik]);
			CandidateHistory::log($other, CandidateAction::StatusChanged, null, [
				'system' => true, 'from' => RecruitmentStatus::InProcess, 'to' => RecruitmentStatus::Failed, 'note' => "Another candidate of $kode was accepted.",
			]);
		}
	}

	/** The PTK closes in its own transaction. */
	public static function closeTalentRequestNow(TrnCandidateModel $accepted, ?string $nik): void
	{
		DB::transaction(fn() => self::closeTalentRequest($accepted, $nik));
	}

	/**
	 * The finalized candidate's posted onboarding failed: the PTK opens again for the next candidate, with the flags the close changed
	 * back as they were. The candidates failed by the close stay failed. Call it inside a transaction.
	 */
	public static function reopenTalentRequest(?string $kode, ?string $nik): void
	{
		$ptk = $kode ? TrnTalentRequestModel::lockForUpdate()->find($kode) : null;
		if (!$ptk || $ptk->closed_at === null) return;

		$now = now(resolve('app_timezone'));
		$history = ['kode_talent_request' => $kode, 'nik' => $nik, 'created_at' => $now];
		$closedFlags = TrnTalentRequestHistoryModel::where('kode_talent_request', $kode)->where('created_at', $ptk->closed_at)
			->whereIn('kolom', ['aktif', 'is_diiklankan'])->pluck('kolom');
		$changes = ['closed_at' => null, 'updated_by' => $nik];
		foreach ($closedFlags as $column) {
			TrnTalentRequestHistoryModel::create([...$history, 'kolom' => $column, 'dari' => 0, 'ke' => 1]);
			$changes[$column] = true;
		}
		$ptk->update($changes);
		TrnTalentRequestHistoryModel::create([...$history, 'kolom' => 'status', 'dari' => 'closed', 'ke' => TalentRequest::find($kode)->status]);
	}

	/**
	 * Sends a posted onboarding to api-hris as a new employee draft (the stage checks first, so a rejection stores nothing). The
	 * caller has checked the onboarding is posted, not sent yet and its candidate's process is not over.
	 *
	 * @return array{failure: array}|array{draft_id: mixed, dilewati: array}
	 */
	public static function sendToHris(TrnOnboardingModel $onboarding, string $token, ?string $user): array
	{
		if (!config('recruitment.hris_api_url')) return ['failure' => ['message' => 'HRIS is not configured (HRIS_API_URL is empty).', 'code' => 422]];

		['payload' => $payload, 'missing' => $missing, 'dilewati' => $dilewati] = HrisTransfer::build($onboarding);
		if ($missing) return ['failure' => ['message' => 'The candidate is missing data HRIS needs.', 'code' => 422, 'data' => ['missing' => $missing]]];

		try {
			$stages = ['/new_employee_form_validation_stage_1'];
			// stage 2 checks the background sections (education, job experience)
			if (isset($payload['formal_education']) || isset($payload['job_experience'])) $stages[] = '/new_employee_form_validation_stage_2';
			foreach ([...$stages, '/new_employee_form'] as $path) {
				[$code, $json] = HrisTransfer::send('POST', $path, $payload, $token);
				if ($failure = self::hrisFailure($code, $json)) return ['failure' => $failure];
			}
		} catch (ConnectionException $e) {
			return ['failure' => ['message' => 'HRIS could not be reached. If it timed out while saving, check HRIS for a draft with this NIK before sending again.', 'code' => 502, 'reason' => 'hris_unreachable']];
		}

		$draftId = $json['data']['id'] ?? null;
		if (!$draftId) return ['failure' => ['message' => 'HRIS answered without a draft id. Check HRIS for a draft with this NIK.', 'code' => 502]];

		DB::transaction(function () use ($onboarding, $draftId, $user) {
			$onboarding->update(['hris_draft_id' => $draftId, 'transferred_at' => now(resolve('app_timezone')), 'updated_by' => $user]);
			CandidateHistory::log($onboarding->candidate, CandidateAction::OnboardingTransferred, RecruitmentStep::Onboarding, ['reference' => $onboarding->id, 'note' => "HRIS draft $draftId"]);
		});

		return ['draft_id' => $draftId, 'dilewati' => $dilewati];
	}

	/**
	 * Turns an api-hris answer that is not a success into a failure, or null when it succeeded: its 400 (with `errors` or only a
	 * message) is our 422 with HRIS's words (`reason` hris_rejected); an expired or unknown token, a 5xx or anything unexpected is our 502.
	 *
	 * @return ?array{message: string, code: int, data?: array, reason?: string}
	 */
	public static function hrisFailure(int $code, ?array $json): ?array
	{
		if ($code >= 200 && $code < 300 && ($json['success'] ?? false) === true) return null;
		if (in_array($code, [400, 422], true) && is_array($json)) {
			return ['message' => 'HRIS rejected the data: ' . ($json['message'] ?? 'see hris_errors'), 'code' => 422,
				'data' => ['hris_errors' => $json['errors'] ?? null], 'reason' => 'hris_rejected'];
		}
		if ($code === 401) return ['message' => 'HRIS did not accept the login token. Log in again.', 'code' => 502];

		return ['message' => "HRIS answered with an unexpected status ($code).", 'code' => 502];
	}

	/** Whether another candidate of the same PTK already has a posted onboarding (only one may be accepted). */
	public static function otherPostedOfPtk(TrnOnboardingModel $onboarding): bool
	{
		$kode = $onboarding->candidate->kode_talent_request;
		if (!$kode) return false;

		return TrnOnboardingModel::where('status', OnboardingStatus::Posted->value)->where('id', '!=', $onboarding->id)
			->whereIn('kode_candidate', TrnCandidateModel::where('kode_talent_request', $kode)->select('kode'))->exists();
	}
}
