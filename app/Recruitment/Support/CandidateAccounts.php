<?php

namespace App\Recruitment\Support;

use App\Recruitment\Enums\CandidateAction;
use App\Recruitment\Models\TrnCandidateAccountModel;
use App\Recruitment\Models\TrnCandidateHistoryModel;
use App\Recruitment\Models\TrnCandidateModel;
use Illuminate\Support\Facades\DB;

/**
 * Issues a candidate's Portal 2 login: automatically when HR picks the candidate (POST /candidates), and again with HR's
 * Generate button (POST /candidates/{kode}/account, also the password reset). One account per email, pointing at one
 * current candidate. The candidate logs in at api-recruitment-login and must change the temporary password first.
 */
class CandidateAccounts
{
	/**
	 * Creates the account, or resets the one that already exists for this email (or for this candidate): it now points at
	 * this candidate, expires in recruitment.account_days, gets a new temporary password, and every open session ends.
	 * The login details are emailed by the account_generated entry (queued, see CandidateEmails). The caller checks that the
	 * candidate is in process and has an email.
	 * Returns ['account' => TrnCandidateAccountModel, 'password' => the plain password, 'email_status' => queued|sent|failed].
	 */
	public static function issue(TrnCandidateModel $candidate, ?string $nik): array
	{
		$email = TrnCandidateAccountModel::normalizeEmail($candidate->email);
		$password = CandidatePassword::generate();
		$expiredAt = now(resolve('app_timezone'))->addDays(config('recruitment.account_days'));

		$account = DB::transaction(function () use ($candidate, $email, $nik, $password, $expiredAt) {
			$byEmail = TrnCandidateAccountModel::where('email', $email)->lockForUpdate()->first();
			$byCandidate = TrnCandidateAccountModel::where('kode_candidate', $candidate->kode)->lockForUpdate()->first();

			// HR changed the candidate's email after an earlier Generate, and the new email already has its own account
			// (another application of the same person): keep that one and drop the account under the old email.
			if ($byEmail && $byCandidate && $byEmail->id !== $byCandidate->id) {
				$byCandidate->delete();
			}

			$account = $byEmail ?? $byCandidate ?? new TrnCandidateAccountModel(['created_by' => $nik]);
			$account->fill([
				'email' => $email,
				'kode_candidate' => $candidate->kode,
				'password' => CandidatePassword::encrypt($password),
				'is_password_temporary' => true,
				'expired_at' => $expiredAt,
				'delete_at' => null,
				'updated_by' => $nik,
			])->save();
			$account->tokens()->delete();
			CandidateHistory::log($candidate, CandidateAction::AccountGenerated, null, ['note' => "Portal 2 login for $email"]);

			return $account;
		});

		// the email is the account_generated entry's (CandidateEmails): queued on the servers, already sent or failed on sync
		$emailStatus = TrnCandidateHistoryModel::where('kode_candidate', $candidate->kode)
			->where('aksi', CandidateAction::AccountGenerated->value)->orderByDesc('id')->value('email_status');

		return ['account' => $account, 'password' => $password, 'email_status' => $emailStatus];
	}
}
