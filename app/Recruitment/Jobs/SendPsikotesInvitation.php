<?php

namespace App\Recruitment\Jobs;

use App\Recruitment\Mail\PsikotesInvitationEmail;
use App\Recruitment\Models\PesertaPsikotesModel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Throwable;

/**
 * One psikotes invitation (spec 2026-10-26-email-queue-design.md). Carries only the participant's email; the password is decrypted
 * when it is sent. No psikotes account or an undecryptable password is logged and dropped at once; a failed send is tried 3 times a
 * minute apart. There is no timeline for it: a failure is only logged, as before. On sync a failure is logged, never thrown.
 */
class SendPsikotesInvitation implements ShouldQueue
{
	use Dispatchable, InteractsWithQueue, Queueable;

	public int $tries = 3;
	public int $backoff = 60;

	public function __construct(public string $email)
	{
	}

	public function handle(): void
	{
		try {
			$peserta = PesertaPsikotesModel::where('email', $this->email)->get()
				->first(fn($p) => strtolower($p->email) === strtolower($this->email));
			if (!$peserta) {
				$this->drop('no psikotes account');
				return;
			}
			try {
				$password = Crypt::decryptString($peserta->password);
			} catch (Throwable $e) {
				$this->drop('the password cannot be decrypted');
				return;
			}

			// the schedule of the attempt the participant takes now: the latest (its batch's, or its own)
			$attempt = $peserta->latestAttempt();
			$start = $attempt->start()?->format('Y-m-d H:i:s');
			$end = $attempt->end()?->format('Y-m-d H:i:s');
			Mail::to($this->email)->send(new PsikotesInvitationEmail($this->email, $password, $start, $end));
		} catch (Throwable $e) {
			if ($this->job?->getConnectionName() !== 'sync') throw $e;
			$this->failed($e);
		}
	}

	public function failed(Throwable $e): void
	{
		Log::info('Email tidak terkirim ' . $this->email . "\nError : " . $e->getMessage());
	}

	/** Can never be sent: logged, no retries. */
	private function drop(string $reason): void
	{
		$this->failed(new RuntimeException($reason));
		$this->delete();
	}
}
