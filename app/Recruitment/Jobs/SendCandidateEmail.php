<?php

namespace App\Recruitment\Jobs;

use App\Recruitment\Support\CandidateEmails;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

/**
 * The email of one timeline entry (spec 2026-10-26-email-queue-design.md). Carries only the entry id and the email's kind; the
 * text (and a password, for the account email) is built when it is sent. 3 tries a minute apart, then email_status = failed.
 * On the sync connection (local, e2e) a failure is written at once and never thrown: SyncQueue would rethrow it after the
 * action was saved and turn it into a 500.
 */
class SendCandidateEmail implements ShouldQueue
{
	use Dispatchable, InteractsWithQueue, Queueable;

	public int $tries = 3;
	public int $backoff = 60;

	public function __construct(public int $historyId, public string $kind)
	{
	}

	public function handle(): void
	{
		try {
			CandidateEmails::deliver($this->historyId, $this->kind);
		} catch (Throwable $e) {
			if ($this->job?->getConnectionName() !== 'sync') throw $e;
			CandidateEmails::failed($this->historyId, $this->kind, $e);
		}
	}

	/** Every try failed (or the email can never be sent). */
	public function failed(Throwable $e): void
	{
		CandidateEmails::failed($this->historyId, $this->kind, $e);
	}
}
