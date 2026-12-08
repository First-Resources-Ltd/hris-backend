<?php

namespace App\Recruitment\Support;

use App\Recruitment\Enums\CandidateAction;
use App\Recruitment\Enums\CandidateForm;
use App\Recruitment\Enums\InterviewStatus;
use App\Recruitment\Jobs\SendCandidateEmail;
use App\Recruitment\Mail\RecruitmentEmail;
use App\Recruitment\Models\MstAlasanModel;
use App\Recruitment\Models\TrnCandidateHistoryModel;
use App\Recruitment\Models\TrnCandidateModel;
use App\Recruitment\Models\TrnDocumentAdministrationModel;
use App\Recruitment\Models\TrnInterviewModel;
use App\Recruitment\Models\TrnJobVacancyModel;
use App\Recruitment\Models\TrnMcuModel;
use App\Recruitment\Models\TrnOfferingModel;
use App\Recruitment\Models\TrnOfferingProposalModel;
use App\Recruitment\Models\TrnOnboardingModel;
use App\Recruitment\Models\TrnTechnicalTestModel;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Emails to the candidate on recruitment events (spec 2026-10-22-candidate-event-emails-design.md). CandidateHistory::log() hands
 * every new timeline entry here; the entries that email get email_status = queued, and once the action's transaction commits (a
 * rolled-back action sends nothing) a SendCandidateEmail job is queued (spec 2026-10-26-email-queue-design.md): sent right after the
 * answer, retried by the scheduler's queue:work (cron, every minute). The outcome is written on the entry (email_status sent / failed, email_error). A failure is
 * logged, never fatal.
 */
class CandidateEmails
{
	/** Events that always email the candidate (status_changed and interview_cancelled are decided case by case). */
	private const EMAILED = [
		CandidateAction::AccountGenerated,
		CandidateAction::InterviewScheduled, CandidateAction::InterviewRescheduled,
		CandidateAction::TechnicalTestAssigned, CandidateAction::TechnicalTestCancelled,
		CandidateAction::DocumentRequestOpened, CandidateAction::DocumentRejected, CandidateAction::DocumentRequestCancelled,
		CandidateAction::FormRejected,
		CandidateAction::OfferingOpened, CandidateAction::OfferingCancelled, CandidateAction::OfferLetterUploaded, CandidateAction::SignedLetterRejected,
		CandidateAction::McuScheduled, CandidateAction::McuRescheduled, CandidateAction::McuCancelled, CandidateAction::McuLetterIssued, CandidateAction::McuLetterReissued,
		CandidateAction::OnboardingPosted, CandidateAction::Withdrawn,
	];

	private const FORM_LABELS = [
		'profile_form' => 'Profil Kandidat', 'application_form' => 'Form Lamaran',
		'cnb_form' => 'Form C&B', 'administration_form' => 'Dokumen Administrasi',
	];

	/** Called by CandidateHistory::log() inside the action's transaction. */
	public static function afterLog(TrnCandidateModel $candidate, TrnCandidateHistoryModel $entry): void
	{
		$kind = self::kind($candidate, $entry);
		if ($kind === null) return;

		// on sync the job sends at once and writes sent / failed itself (and the DB may not know `queued` yet)
		if (config('queue.default') !== 'sync') $entry->forceFill(['email_status' => 'queued'])->save();
		// runs at once when there is no transaction; on the sync connection the job sends right here, as before
		DB::afterCommit(function () use ($entry, $kind) {
			SendCandidateEmail::dispatch($entry->id, $kind);
			AfterResponse::workQueue();
		});
	}

	/** Which email this entry sends, or null. */
	private static function kind(TrnCandidateModel $candidate, TrnCandidateHistoryModel $entry): ?string
	{
		if (in_array($entry->aksi, self::EMAILED, true)) return $entry->aksi->value;

		if ($entry->aksi === CandidateAction::InterviewCancelled) {
			// a "no show" closes the interview too; only a called-off interview is news for the candidate
			return TrnInterviewModel::find($entry->id_referensi)?->status === InterviewStatus::Cancelled ? 'interview_cancelled' : null;
		}

		if ($entry->aksi === CandidateAction::StatusChanged) {
			if ($entry->ke === 'failed' && $entry->dari !== 'failed') {
				// "process ended" is sent once, even when the candidate fails again after a reopen; one still in the queue counts as
				// sent, one that failed does not (the candidate gets the news at least once)
				$alreadySent = TrnCandidateHistoryModel::where('kode_candidate', $candidate->kode)->where('id', '!=', $entry->id)
					->where('aksi', CandidateAction::StatusChanged->value)->where('ke', 'failed')->whereIn('email_status', ['queued', 'sent'])->exists();

				return $alreadySent ? null : 'failed';
			}
			if ($entry->dari === 'failed' && $entry->ke === 'in_process') return 'reopened';
		}

		return null;
	}

	/**
	 * Sends the email of a timeline entry (SendCandidateEmail) and marks it sent. A send that may work on a later try throws (the
	 * queue retries it); one that never can (no valid address, the account email after the password was changed) is marked failed.
	 */
	public static function deliver(int $historyId, string $kind): void
	{
		$entry = TrnCandidateHistoryModel::find($historyId);
		$candidate = $entry ? TrnCandidateModel::find($entry->kode_candidate) : null;
		if (!$entry || !$candidate) return;

		$recipient = $kind === 'account_generated' ? ($candidate->account?->email ?: $candidate->email) : $candidate->email;
		$never = match (true) {
			!filter_var($recipient, FILTER_VALIDATE_EMAIL) => 'The candidate has no valid email address.',
			$kind === 'account_generated' && !$candidate->account => 'The candidate has no account any more.',
			// the stored password is now the candidate's own: never email it
			$kind === 'account_generated' && !$candidate->account->is_password_temporary => 'The candidate has already changed the password.',
			default => null,
		};
		if ($never) {
			self::failed($historyId, $kind, new RuntimeException($never));
			return;
		}

		Mail::to($recipient)->send($kind === 'account_generated' ? self::accountEmail($candidate) : self::build($candidate, $entry, $kind));
		self::mark($historyId, 'sent', null);
	}

	/** The email of the entry could not be sent: logged and written on the entry. */
	public static function failed(int $historyId, string $kind, Throwable $e): void
	{
		Log::warning("Candidate email ($kind) failed: {$e->getMessage()}", ['history' => $historyId]);
		self::mark($historyId, 'failed', Str::limit($e->getMessage(), 250));
	}

	private static function mark(int $historyId, string $status, ?string $error): void
	{
		try {
			TrnCandidateHistoryModel::whereKey($historyId)->update(['email_status' => $status, 'email_error' => $error]);
		} catch (Throwable $e) {
			// the action is already saved: never turn it into an error
			Log::warning("Candidate email status not saved: {$e->getMessage()}", ['history' => $historyId]);
		}
	}

	/** The Portal 2 login (Generate). The password is read from the account now, so a newer Generate sends the newer one. */
	private static function accountEmail(TrnCandidateModel $candidate): RecruitmentEmail
	{
		$account = $candidate->account;

		return new RecruitmentEmail(
			body: 'Terima kasih telah mengikuti proses rekrutmen kami. Anda dapat melanjutkan proses rekrutmen melalui **portal kandidat** dengan data berikut:',
			subjectLine: 'Akses Portal Rekrutmen',
			recipientName: $candidate->fullName(),
			details: ['Email' => $account->email, 'Password' => CandidatePassword::decrypt($account->password), 'Berlaku sampai' => $account->expired_at->format('d-m-Y H:i')],
			actionUrl: config('recruitment.portal_login_url'),
			actionText: 'Masuk ke Portal',
			outro: "Anda wajib mengganti password setelah login pertama kali. Jangan bagikan data ini kepada siapa pun.\nJika akses Anda telah berakhir, silakan hubungi tim HR kami.",
		);
	}

	private static function build(TrnCandidateModel $candidate, TrnCandidateHistoryModel $entry, string $kind): RecruitmentEmail
	{
		$posisi = self::position($candidate);
		$ref = $entry->id_referensi;
		$at = fn($value) => $value ? Carbon::parse($value)->locale('id')->translatedFormat('l, d F Y \p\u\k\u\l H:i') . ' WIB' : '-';
		$day = fn($value) => $value ? Carbon::parse($value)->locale('id')->translatedFormat('l, d F Y') : '-';

		[$subject, $body, $details, $outro, $attachments] = match ($kind) {
			'interview_scheduled', 'interview_rescheduled' => (function () use ($ref, $posisi, $at, $kind) {
				$interview = TrnInterviewModel::find($ref);
				return [
					($kind === 'interview_scheduled' ? 'Undangan Interview' : 'Perubahan Jadwal Interview') . " – $posisi",
					$kind === 'interview_scheduled'
						? "Anda kami undang untuk mengikuti **interview** untuk posisi **$posisi** pada jadwal berikut:"
						: "Jadwal **interview** Anda untuk posisi **$posisi** telah **diubah** menjadi:",
					array_filter(['Waktu' => $at($interview?->waktu_mulai), 'Selesai' => $interview?->waktu_selesai ? $at($interview->waktu_selesai) : null,
						'Metode' => $interview?->metode === 'online' ? 'Online' : 'Tatap muka', 'Lokasi' => $interview?->lokasi, 'Link' => $interview?->link,
						// the recruiter's note to the candidate, under the schedule (UAT 2026-11-30)
						'Catatan dari Recruiter' => $interview?->catatan_kandidat]),
					'Undangan kalender terlampir. Mohon hadir 10 menit sebelum jadwal.',
					$interview ? [self::ics($interview, $posisi, false)] : [],
				];
			})(),
			'interview_cancelled' => (function () use ($ref, $posisi, $at) {
				$interview = TrnInterviewModel::find($ref);
				return ["Interview Dibatalkan – $posisi", "Interview Anda untuk posisi **$posisi** pada jadwal berikut **dibatalkan**:",
					['Waktu' => $at($interview?->waktu_mulai)], 'Kami akan menghubungi Anda untuk jadwal berikutnya.', $interview ? [self::ics($interview, $posisi, true)] : []];
			})(),
			'technical_test_assigned' => (function () use ($ref, $posisi, $at) {
				$test = TrnTechnicalTestModel::find($ref);
				return ["Technical Test – $posisi", "Anda mendapatkan **technical test** untuk posisi **$posisi**.",
					['Instruksi' => Str::limit((string) $test?->deskripsi, 500), 'Batas waktu' => $at($test?->deadline)],
					'Silakan unduh brief (bila ada) dan unggah jawaban Anda dalam bentuk .zip melalui portal sebelum batas waktu.', []];
			})(),
			'technical_test_cancelled' => ["Technical Test Dibatalkan – $posisi", "Technical test Anda untuk posisi **$posisi** **dibatalkan**. Anda tidak perlu mengunggah jawaban.", [], null, []],
			'document_request_opened' => (function () use ($ref, $posisi, $at) {
				$request = TrnDocumentAdministrationModel::with('items.dokumen')->find($ref);
				return ["Permintaan Dokumen Administrasi – $posisi", "Untuk melanjutkan proses rekrutmen posisi **$posisi**, mohon unggah **dokumen berikut** melalui portal:",
					array_filter(['Dokumen' => $request?->items->map(fn($item) => '• ' . ($item->dokumen?->nama ?? $item->kode_dokumen))->implode("\n"),
						'Batas waktu' => $request?->deadline ? $at($request->deadline) : null]), null, []];
			})(),
			'document_rejected' => ["Dokumen Perlu Diunggah Ulang – $posisi", 'Ada **dokumen** Anda yang perlu **diunggah ulang**:',
				['Dokumen dan alasan' => (string) $entry->catatan], 'Silakan unggah ulang dokumen tersebut melalui portal.', []],
			'document_request_cancelled' => ["Permintaan Dokumen Dibatalkan – $posisi", "Permintaan dokumen administrasi untuk posisi **$posisi** **dibatalkan**. Dokumen yang belum diunggah tidak perlu dikirim.", [], null, []],
			'form_rejected' => (function () use ($entry, $posisi) {
				[$form, $note] = array_pad(explode(': ', (string) $entry->catatan, 2), 2, null);
				return ["Form Perlu Diperbaiki – $posisi", 'HR mengembalikan **' . (self::FORM_LABELS[$form] ?? $form) . '** Anda untuk diperbaiki.',
					array_filter(['Catatan HR' => $note]), 'Silakan perbaiki dan kirim ulang melalui portal.', []];
			})(),
			'offering_opened' => ["Penawaran Kerja – $posisi", "Selamat, proses Anda untuk posisi **$posisi** berlanjut ke tahap **offering**.", [],
				'Silakan isi **form C&B** (kompensasi dan benefit) melalui portal.', []],
			'offering_cancelled' => ["Proses Offering Dibatalkan – $posisi", "Proses offering untuk posisi **$posisi** **dibatalkan** oleh HR. Kami akan menghubungi Anda untuk langkah berikutnya.", [], null, []],
			'offer_letter_uploaded' => (function () use ($ref, $posisi) {
				$proposal = TrnOfferingProposalModel::find($ref);
				$path = CandidateFiles::absolutePath($proposal?->letter_url, TrnOfferingModel::DISK);
				// a letter sent from the approved C&B proposal has no file: it is rendered from its stored content
				$attachment = $proposal?->isi_surat
					? [['data' => OfferingLetter::render($proposal->isi_surat, OfferingLetter::signatureFromDisk($proposal->ttd_url)),
						'name' => OfferingLetter::fileName($proposal->isi_surat), 'mime' => 'application/pdf']]
					: ($path && is_file($path) ? [['path' => $path, 'name' => $proposal->letter_nama_file ?: 'offer-letter.pdf']] : []);
				return ["Offer Letter – $posisi", "**Offer letter** untuk posisi **$posisi** sudah tersedia.", [],
					'Silakan unduh offer letter (terlampir dan tersedia di portal), tandatangani, lalu unggah kembali melalui portal.',
					$attachment];
			})(),
			'signed_letter_rejected' => (function () use ($entry, $posisi) {
				$reason = $entry->kode_alasan ? MstAlasanModel::whereKey($entry->kode_alasan)->value('nama') : null;
				return ["Offer Letter Perlu Diunggah Ulang – $posisi", 'Offer letter bertanda tangan yang Anda unggah **belum dapat diterima**.',
					array_filter(['Alasan' => $reason, 'Catatan' => $entry->catatan]), 'Silakan unggah ulang offer letter yang sudah ditandatangani melalui portal.', []];
			})(),
			'mcu_scheduled', 'mcu_rescheduled', 'mcu_letter_issued', 'mcu_letter_reissued' => (function () use ($ref, $posisi, $at, $kind) {
				$mcu = TrnMcuModel::with('lab')->find($ref);
				$titles = ['mcu_scheduled' => 'Jadwal Medical Check-Up', 'mcu_rescheduled' => 'Perubahan Jadwal Medical Check-Up',
					'mcu_letter_issued' => 'Surat Medical Check-Up', 'mcu_letter_reissued' => 'Surat Medical Check-Up (Revisi)'];
				$bodies = ['mcu_scheduled' => "Anda dijadwalkan mengikuti **medical check-up** untuk posisi **$posisi**:",
					'mcu_rescheduled' => "Jadwal **medical check-up** Anda untuk posisi **$posisi** telah **diubah** menjadi:",
					'mcu_letter_issued' => "**Surat pengantar medical check-up** Anda untuk posisi **$posisi** telah terbit:",
					'mcu_letter_reissued' => "**Surat pengantar medical check-up** Anda untuk posisi **$posisi** telah **diperbarui**:"];
				return ["{$titles[$kind]} – $posisi", $bodies[$kind],
					array_filter(['Nomor surat' => str_starts_with($kind, 'mcu_letter') ? $mcu?->candidate?->nomor_mcu : null, 'Waktu' => $at($mcu?->tanggal),
						'Laboratorium' => $mcu?->lab?->nama, 'Alamat laboratorium' => $mcu?->lab?->alamat, 'Telepon' => $mcu?->lab?->telp, 'Lokasi pemeriksaan' => $mcu?->alamat]),
					str_starts_with($kind, 'mcu_letter') ? 'Surat dapat dilihat di portal. Bawa surat tersebut saat pemeriksaan.' : 'Surat pengantar akan tersedia di portal.', []];
			})(),
			'mcu_cancelled' => ["Medical Check-Up Dibatalkan – $posisi", "Jadwal **medical check-up** Anda untuk posisi **$posisi** **dibatalkan**. Mohon tidak datang ke laboratorium sesuai jadwal tersebut.", [],
				'Kami akan menghubungi Anda bila ada jadwal baru.', []],
			'onboarding_posted' => (function () use ($ref, $posisi, $day) {
				$onboarding = TrnOnboardingModel::find($ref);
				return ["Selamat Bergabung – $posisi", "Selamat! Anda **diterima** untuk posisi **$posisi**.", ['Tanggal bergabung' => $day($onboarding?->tanggal_bergabung)],
					'Detail hari pertama akan diinformasikan oleh tim HR.', []];
			})(),
			'failed' => ["Proses Rekrutmen – $posisi", "Proses rekrutmen Anda untuk posisi **$posisi** telah **selesai**. Terima kasih atas waktu dan minat Anda untuk bergabung bersama First Resources.", [],
				'Kami berharap dapat bertemu Anda pada kesempatan lainnya.', []],
			'withdrawn' => ["Pengunduran Diri Diterima – $posisi", "Pengunduran diri Anda dari proses rekrutmen posisi **$posisi** telah kami terima.", [],
				'Terima kasih atas waktu dan minat Anda.', []],
			'reopened' => ["Proses Rekrutmen Dilanjutkan – $posisi", "Proses rekrutmen Anda untuk posisi **$posisi** **dilanjutkan**.", [], 'Silakan cek portal untuk langkah berikutnya.', []],
		};

		$hasAccount = $candidate->account()->exists() && in_array($kind, self::PORTAL_KINDS, true);

		return new RecruitmentEmail(
			body: $body,
			subjectLine: $subject,
			recipientName: $candidate->fullName(),
			details: $details,
			actionUrl: $hasAccount ? config('recruitment.portal_login_url') : null,
			actionText: 'Buka Portal',
			attachmentFiles: $attachments,
			outro: $outro,
			contact: self::recruiter($candidate),
		);
	}

	/** Emails whose next step is in the portal: the button is shown when the candidate has an account. */
	private const PORTAL_KINDS = [
		'technical_test_assigned', 'document_request_opened', 'document_rejected', 'form_rejected', 'offering_opened', 'offer_letter_uploaded',
		'signed_letter_rejected', 'mcu_scheduled', 'mcu_rescheduled', 'mcu_letter_issued', 'mcu_letter_reissued', 'reopened',
		'interview_scheduled', 'interview_rescheduled',
	];

	public static function position(TrnCandidateModel $candidate): string
	{
		$ptk = $candidate->kode_talent_request ? TalentRequest::find($candidate->kode_talent_request) : null;

		return $ptk?->posisi_nama ?: 'yang Anda lamar';
	}

	/** The recruiter assigned on the vacancy of the candidate's PTK: {nama, email}, or null (no contact, no reply-to). */
	public static function recruiter(TrnCandidateModel $candidate): ?array
	{
		$nik = $candidate->kode_talent_request ? TrnJobVacancyModel::where('kode_talent_request', $candidate->kode_talent_request)->value('nik_recruiter') : null;
		$row = $nik ? DB::table(resolve('db_prefix') . resolve('db_hr_master') . 'mst_biodata')->where('nik', $nik)->first(['nama', 'email_kantor']) : null;

		return $row ? ['nama' => $row->nama, 'email' => $row->email_kantor ?: null] : null;
	}

	/**
	 * The calendar invite of an interview. A reschedule makes a new interview row, so the UID is the first session of the chain and
	 * SEQUENCE how many times it moved: a calendar updates the event instead of adding one. A cancel sends METHOD:CANCEL.
	 */
	public static function ics(TrnInterviewModel $interview, string $posisi, bool $cancel): array
	{
		$root = $interview; $sequence = 0;
		while ($root->kode_interview_sebelumnya && ($previous = TrnInterviewModel::find($root->kode_interview_sebelumnya))) { $root = $previous; $sequence++; }

		$tz = resolve('app_timezone');
		$utc = fn($value) => Carbon::parse($value, $tz)->utc()->format('Ymd\THis\Z');
		$start = Carbon::parse($interview->waktu_mulai, $tz);
		$end = $interview->waktu_selesai ? Carbon::parse($interview->waktu_selesai, $tz) : $start->copy()->addHour();
		$text = fn(?string $value) => str_replace(["\\", ';', ',', "\n"], ["\\\\", '\;', '\,', '\n'], (string) $value);

		$lines = [
			'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//First Resources//Recruitment//ID', 'CALSCALE:GREGORIAN', 'METHOD:' . ($cancel ? 'CANCEL' : 'REQUEST'),
			'BEGIN:VEVENT',
			"UID:interview-{$root->id}@recruitment.fr-hrm.com",
			'SEQUENCE:' . ($cancel ? $sequence + 1 : $sequence),
			'DTSTAMP:' . now()->utc()->format('Ymd\THis\Z'),
			'DTSTART:' . $utc($start), 'DTEND:' . $utc($end),
			'SUMMARY:' . $text("Interview – $posisi"),
			'LOCATION:' . $text($interview->lokasi ?: $interview->link),
			'DESCRIPTION:' . $text(trim("Interview First Resources untuk posisi $posisi." . ($interview->link ? "\nLink: {$interview->link}" : ''))),
			'STATUS:' . ($cancel ? 'CANCELLED' : 'CONFIRMED'),
			'END:VEVENT', 'END:VCALENDAR',
		];

		return ['data' => implode("\r\n", $lines) . "\r\n", 'name' => 'interview.ics', 'mime' => 'text/calendar; method=' . ($cancel ? 'CANCEL' : 'REQUEST')];
	}
}
