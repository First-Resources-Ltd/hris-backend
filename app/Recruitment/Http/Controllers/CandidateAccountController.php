<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Enums\CandidateAction;
use App\Recruitment\Models\TrnCandidateAccountModel;
use App\Recruitment\Models\TrnCandidateModel;
use App\Recruitment\Support\CandidateAccounts;
use App\Recruitment\Support\CandidateHistory;
use App\Recruitment\Support\CandidatePassword;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * HR's buttons for a candidate's Portal 2 login (/candidates/{kode}/account). The candidate logs in at
 * api-recruitment-login with their email and the generated password, and must change it first.
 * One account per email, pointing at one current candidate.
 */
class CandidateAccountController extends BaseController
{
	/**
	 * POST /candidates/{kode}/account — Generate. Creates the account, or resets the one that already exists for this
	 * email (or for this candidate): it now points at this candidate, expires in 14 days, gets a new temporary password,
	 * and every open session ends. The password is emailed (queued, see CandidateEmails) and also returned here once, in case the
	 * email fails; email_status tells whether it is queued, sent or failed.
	 */
	public function generate(Request $request, TrnCandidateModel $candidate)
	{
		if (!$candidate->isInProcess()) {
			return $this->jsonFalse("A candidate who is {$candidate->status_rekrutmen->value} cannot get an account.", 409);
		}

		$email = TrnCandidateAccountModel::normalizeEmail($candidate->email);
		if ($email === '') {
			return response()->json(['success' => false, 'message' => 'The candidate has no email.', 'data' => ['missing' => ['email']]], 422);
		}

		$issued = CandidateAccounts::issue($candidate, $this->nik($request));
		$account = $issued['account'];
		$password = $issued['password'];
		$emailStatus = $issued['email_status'];

		return $this->jsonTrue([
			'data' => [
				'email' => $account->email,
				'password' => $password,
				'expired_at' => $account->expired_at->format('Y-m-d H:i:s'),
				'email_status' => $emailStatus,
			],
			'message' => match ($emailStatus) {
				'sent' => 'Account generated and sent to the candidate.',
				'queued' => 'Account generated. The login details are being emailed to the candidate.',
				default => 'Account generated, but the email could not be sent. Please give the candidate the password yourself.',
			},
		]);
	}

	/**
	 * POST /candidates/{kode}/account/extend — the account expires 14 days from now, even if it had already expired.
	 * Not while the deletion countdown runs (the candidate failed or withdrew).
	 */
	public function extend(Request $request, TrnCandidateModel $candidate)
	{
		$account = $candidate->account;
		if (!$account) return $this->jsonFalse('This candidate has no account. Generate one first.', 404);
		if ($account->delete_at) {
			return $this->jsonFalse('The account is scheduled for deletion because the candidate is no longer in process.', 409);
		}

		DB::transaction(function () use ($account, $candidate, $request) {
			$account->update([
				'expired_at' => now(resolve('app_timezone'))->addDays(config('recruitment.account_days')),
				'updated_by' => $this->nik($request),
			]);
			CandidateHistory::log($candidate, CandidateAction::AccountExtended, null, ['note' => "Until {$account->expired_at->format('Y-m-d H:i')}"]);
		});

		return $this->jsonTrue(['data' => $this->summary($account), 'message' => 'Account extended.']);
	}

	/** GET /candidates/{kode}/account/password — the generated password, only until the candidate changes it. */
	public function password(TrnCandidateModel $candidate)
	{
		$account = $candidate->account;
		if (!$account) return $this->jsonFalse('This candidate has no account. Generate one first.', 404);
		if (!$account->is_password_temporary) {
			return $this->jsonFalse(['message' => 'The candidate has changed the password. Generate a new one if they lost it.', 'password_changed' => true], 409);
		}

		return $this->jsonTrue(['data' => ['email' => $account->email, 'password' => CandidatePassword::decrypt($account->password)]]);
	}

	private function summary(TrnCandidateAccountModel $account): array
	{
		return [
			'email' => $account->email,
			'expired_at' => $account->expired_at->format('Y-m-d H:i:s'),
			'is_password_temporary' => $account->is_password_temporary,
			'delete_at' => $account->delete_at?->format('Y-m-d H:i:s'),
			'last_login_at' => $account->last_login_at?->format('Y-m-d H:i:s'),
		];
	}
}
