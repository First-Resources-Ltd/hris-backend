<?php

namespace App\Recruitment\Support;

use App\Recruitment\Jobs\SendInterviewerEmail;
use App\Recruitment\Mail\RecruitmentEmail;
use App\Recruitment\Models\TrnInterviewModel;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

/**
 * Emails to the invited users of an interview (the user's call, 2026-10-28): the invitation when they are added to a session,
 * the new time when it is rescheduled, the cancellation when it is called off, and the user form link (for the form filler, also
 * in the invitation and the reschedule email). Sent to the office email in mst_biodata, with
 * the same calendar invite as the candidate's. Queued after the action's transaction commits (SendInterviewerEmail); a
 * failure is logged, never fatal. The candidate's own emails stay in CandidateEmails.
 */
class InterviewerEmails
{
	public const INVITED = 'invited';
	public const RESCHEDULED = 'rescheduled';
	public const CANCELLED = 'cancelled';
	/** Only the user form link (a resend from HRIS, or a user who became the form filler). */
	public const FORM_LINK = 'form_link';

	/**
	 * Queues one email per NIK once the transaction commits.
	 *
	 * @param string[] $niks
	 */
	public static function queue(int $interviewId, array $niks, string $kind): void
	{
		if (!$niks) return;
		DB::afterCommit(function () use ($interviewId, $niks, $kind) {
			foreach ($niks as $nik) SendInterviewerEmail::dispatch($interviewId, $nik, $kind);
			AfterResponse::workQueue();
		});
	}

	/** Office email and name per NIK: [nik => {nama, email_kantor}]. */
	public static function people(array $niks): array
	{
		if (!$niks) return [];

		return DB::table(resolve('db_prefix') . resolve('db_hr_master') . 'mst_biodata')->whereIn('nik', $niks)
			->get(['nik', 'nama', 'email_kantor'])->keyBy('nik')->all();
	}

	/** Sends one email. Throws when it may work on a later try; an address that can never work is only logged. */
	public static function deliver(int $interviewId, string $nik, string $kind): void
	{
		$interview = TrnInterviewModel::with('candidate')->find($interviewId);
		$person = self::people([$nik])[$nik] ?? null;
		if (!$interview || !$interview->candidate) return;
		if (!filter_var($person?->email_kantor, FILTER_VALIDATE_EMAIL)) {
			self::failed($interviewId, $nik, $kind, new RuntimeException('The interviewer has no valid office email.'));
			return;
		}

		Mail::to($person->email_kantor)->send(self::build($interview, $nik, $person->nama, $kind));
	}

	public static function failed(int $interviewId, string $nik, string $kind, \Throwable $e): void
	{
		Log::warning("Interviewer email ($kind) failed: {$e->getMessage()}", ['interview' => $interviewId, 'nik' => $nik]);
	}

	private static function build(TrnInterviewModel $interview, string $nik, ?string $nama, string $kind): RecruitmentEmail
	{
		$candidate = $interview->candidate;
		$posisi = CandidateEmails::position($candidate);
		$at = fn($value) => $value ? Carbon::parse($value)->locale('id')->translatedFormat('l, d F Y \p\u\k\u\l H:i') . ' WIB' : '-';
		$interviewer = $interview->interviewers()->where('nik', $nik)->first();
		$fillsForm = (bool) $interviewer?->pengisi_form;
		// the user form filler opens the form from the email, without login
		$link = $fillsForm && $kind !== self::CANCELLED ? $interviewer->formLink() : null;
		$until = $interviewer?->formLinkExpiresAt($interview)?->locale('id')->translatedFormat('l, d F Y');

		[$subject, $body] = match ($kind) {
			self::RESCHEDULED => ["Perubahan Jadwal Interview Kandidat – $posisi", "Jadwal **interview** kandidat **{$candidate->fullName()}** untuk posisi **$posisi** telah **diubah** menjadi:"],
			self::CANCELLED => ["Interview Kandidat Dibatalkan – $posisi", "Interview kandidat **{$candidate->fullName()}** untuk posisi **$posisi** pada jadwal berikut **dibatalkan**:"],
			self::FORM_LINK => ["Form Penilaian Interview – $posisi", "Berikut link **form penilaian interview** untuk kandidat **{$candidate->fullName()}** posisi **$posisi**:"],
			default => ["Undangan Interview Kandidat – $posisi", "Anda diundang sebagai **interviewer** untuk kandidat **{$candidate->fullName()}** posisi **$posisi** pada jadwal berikut:"],
		};
		$details = $kind === self::CANCELLED
			? ['Kandidat' => $candidate->fullName(), 'Waktu' => $at($interview->waktu_mulai)]
			: array_filter([
				'Kandidat' => $candidate->fullName(), 'Posisi' => $posisi, 'Waktu' => $at($interview->waktu_mulai),
				'Selesai' => $interview->waktu_selesai ? $at($interview->waktu_selesai) : null,
				'Metode' => $interview->metode === 'online' ? 'Online' : 'Tatap muka', 'Lokasi' => $interview->lokasi, 'Link' => $interview->link,
			]);
		$formText = "Anda dipilih untuk mengisi **form penilaian interview** dari sisi user. Buka link di tombol di atas, masukkan **NIK** Anda, "
			. 'lalu isi dan kirim form. Setiap kriteria wajib diberi catatan evaluasi minimal 30 karakter. Form yang sudah dikirim masih bisa '
			. 'Anda ubah selama belum disetujui' . ($until ? ", dan link berlaku sampai **$until**." : '.')
			. "\nLink ini khusus untuk Anda, mohon tidak diteruskan ke orang lain.";
		$outro = match (true) {
			$kind === self::CANCELLED => 'Kalender Anda akan diperbarui otomatis.',
			$kind === self::FORM_LINK => $formText,
			$fillsForm => "Undangan kalender terlampir.\n$formText",
			default => 'Undangan kalender terlampir.',
		};

		return new RecruitmentEmail(
			body: $body,
			subjectLine: $subject,
			recipientName: $nama,
			details: $details,
			actionUrl: $link,
			actionText: 'Isi Form Penilaian',
			attachmentFiles: $kind === self::FORM_LINK ? [] : [CandidateEmails::ics($interview, $posisi, $kind === self::CANCELLED)],
			outro: $outro,
			contact: CandidateEmails::recruiter($candidate),
		);
	}
}
