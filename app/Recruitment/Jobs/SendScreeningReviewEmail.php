<?php

namespace App\Recruitment\Jobs;

use App\Recruitment\Mail\RecruitmentEmail;
use App\Recruitment\Models\TrnCandidateScreeningReviewModel;
use App\Recruitment\Support\CandidateEmails;
use App\Recruitment\Support\InterviewerEmails;
use App\Recruitment\Support\ScreeningReview;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * One email about a screening review (ScreeningReview): `sent` to a user asked to decide (their office email; no link, the action
 * is in MSS only; a Shortlist batch of one PTK is one email with every CV), `decided` to the PTK's recruiter. Never to the candidate. 3 tries a minute apart; an address that can never
 * work is only logged; on the sync connection a failure is only logged (see SendCandidateEmail).
 */
class SendScreeningReviewEmail implements ShouldQueue
{
	use Dispatchable, InteractsWithQueue, Queueable;

	public const SENT = 'sent';
	public const DECIDED = 'decided';

	public int $tries = 3;
	public int $backoff = 60;

	/** The review the email is about (the first of a batch). */
	public int $reviewId;

	/** @var int[] every review of a `sent` batch, one PTK (Shortlist, UAT 2026-12-01) */
	public array $reviewIds;

	/**
	 * @param int|int[] $reviewId one review, or a Shortlist batch for `sent`
	 * @param string $to a NIK, or 'recruiter'
	 */
	public function __construct(int|array $reviewId, public string $to, public string $kind)
	{
		$this->reviewIds = array_values(array_map('intval', (array) $reviewId));
		$this->reviewId = $this->reviewIds[0];
	}

	public function handle(): void
	{
		try {
			$this->deliver();
		} catch (Throwable $e) {
			if ($this->job?->getConnectionName() !== 'sync') throw $e;
			$this->failed($e);
		}
	}

	private function deliver(): void
	{
		$review = TrnCandidateScreeningReviewModel::with('candidate')->find($this->reviewId);
		$candidate = $review?->candidate;
		if (!$candidate) return;

		if ($this->to === 'recruiter') {
			$person = CandidateEmails::recruiter($candidate);
			$nama = $person['nama'] ?? null;
			$email = $person['email'] ?? null;
		} else {
			$row = InterviewerEmails::people([$this->to])[$this->to] ?? null;
			$nama = $row?->nama;
			$email = $row?->email_kantor;
		}
		if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
			Log::warning("Screening review email ($this->kind) not sent: no valid office email.", ['review' => $this->reviewId, 'to' => $this->to]);
			return;
		}

		$posisi = CandidateEmails::position($candidate);
		$details = ['Kandidat' => $candidate->fullName(), 'Posisi' => $posisi, 'PTK' => $review->kode_talent_request];
		if ($this->kind === self::DECIDED) {
			$by = $review->diputuskan_by ? (ScreeningReview::names([$review->diputuskan_by])[$review->diputuskan_by] ?? $review->diputuskan_by) : '-';
			$approved = $review->status->value === 'approved';
			$details += [
				'Keputusan' => $approved ? 'Disetujui' : 'Ditolak',
				'Oleh' => $by,
				'Waktu' => $review->diputuskan_at ? Carbon::parse($review->diputuskan_at)->locale('id')->translatedFormat('l, d F Y H:i') . ' WIB' : '-',
			];
			if (!$approved) $details['Alasan'] = $review->alasan ?: '-';
			$mail = new RecruitmentEmail(
				body: "Hasil screening kandidat **{$candidate->fullName()}** untuk posisi **$posisi** sudah diputuskan oleh user:",
				subjectLine: ($approved ? 'Kandidat Disetujui User' : 'Kandidat Ditolak User') . " – $posisi",
				recipientName: $nama,
				details: $details,
				outro: $approved ? 'Kandidat sudah bisa dilanjutkan ke tahap berikutnya di HRIS.' : 'Kandidat dinyatakan tidak lolos screening.',
			);
		} else {
			// a Shortlist batch: one email with every candidate and every CV (UAT 2026-12-01)
			$batch = TrnCandidateScreeningReviewModel::with('candidate')->whereKey($this->reviewIds)->orderBy('id')->get()
				->pluck('candidate')->filter()->values();
			if ($batch->isEmpty()) $batch = collect([$candidate]);
			$single = $batch->count() === 1;
			if (!$single) {
				$details = ['Kandidat' => $batch->map(fn($c) => $c->fullName())->implode(', '), 'Posisi' => $posisi, 'PTK' => $review->kode_talent_request];
			}
			$mail = new RecruitmentEmail(
				body: $single
					? "CV kandidat **{$candidate->fullName()}** untuk posisi **$posisi** sudah lolos screening HR dan menunggu persetujuan Anda."
					: "CV **{$batch->count()} kandidat** untuk posisi **$posisi** sudah lolos screening HR dan menunggu persetujuan Anda.",
				subjectLine: $single ? "Persetujuan Kandidat – $posisi" : "Persetujuan {$batch->count()} Kandidat – $posisi",
				recipientName: $nama,
				details: $details,
				outro: ($single ? 'CV kandidat terlampir.' : 'CV setiap kandidat terlampir.')
					. " Buka aplikasi **ESS → MSS → Candidate Approval** lalu **Approve** atau **Reject** setiap kandidat.\n"
					. 'Bila CV ini dikirim ke beberapa orang, keputusan pertama dari salah satu penerima yang berlaku.',
				contact: CandidateEmails::recruiter($candidate),
				attachmentFiles: $batch->flatMap(fn($c) => self::cv($c))->values()->all(),
			);
		}

		Mail::to($email)->send($mail);
	}

	/** The candidate's CV as a mail attachment (UAT 2026-11-30), or none when the file is missing. */
	private static function cv(\App\Recruitment\Models\TrnCandidateModel $candidate): array
	{
		try {
			$data = \App\Recruitment\Support\CandidateFiles::get($candidate->cv_url, 'cv');
		} catch (Throwable $e) {
			Log::warning("Screening review email: the CV could not be read: {$e->getMessage()}", ['candidate' => $candidate->kode]);
			$data = null;
		}
		if ($data === null) return [];
		$name = trim(preg_replace('/[^A-Za-z0-9 ._-]+/', '', $candidate->fullName())) ?: $candidate->kode;

		return [['data' => $data, 'name' => "CV - $name.pdf", 'mime' => 'application/pdf']];
	}

	public function failed(Throwable $e): void
	{
		Log::warning("Screening review email ($this->kind) failed: {$e->getMessage()}", ['review' => $this->reviewId, 'to' => $this->to]);
	}
}
