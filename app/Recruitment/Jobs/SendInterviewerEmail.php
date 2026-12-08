<?php

namespace App\Recruitment\Jobs;

use App\Recruitment\Support\InterviewerEmails;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

/**
 * One interview email to an invited user (InterviewerEmails). 3 tries a minute apart; on the sync connection a failure is only
 * logged, never thrown (see SendCandidateEmail).
 */
class SendInterviewerEmail implements ShouldQueue
{
	use Dispatchable, InteractsWithQueue, Queueable;

	public int $tries = 3;
	public int $backoff = 60;

	public function __construct(public int $interviewId, public string $nik, public string $kind)
	{
	}

	public function handle(): void
	{
		try {
			InterviewerEmails::deliver($this->interviewId, $this->nik, $this->kind);
		} catch (Throwable $e) {
			if ($this->job?->getConnectionName() !== 'sync') throw $e;
			InterviewerEmails::failed($this->interviewId, $this->nik, $this->kind, $e);
		}
	}

	public function failed(Throwable $e): void
	{
		InterviewerEmails::failed($this->interviewId, $this->nik, $this->kind, $e);
	}
}
