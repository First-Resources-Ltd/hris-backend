<?php

namespace App\Recruitment\Mail;

use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * The psikotes invitation: the login to the psikotes site (PSIKOTES_URL) and how to take the test, in First Resources' layout
 * (emails.psikotes-invitation). Text of api-talent-acquisition's emails.psikotest. Sent by the SendPsikotesInvitation job (queued): it logs a failure.
 */
class PsikotesInvitationEmail extends Mailable
{
	use Queueable, SerializesModels;

	/** Shown as a list under "Petunjuk pelaksanaan". */
	public const INSTRUCTIONS = [
		'Gunakan laptop atau komputer untuk mengerjakan tes.',
		'Pastikan perangkat memiliki kamera (video) dan audio yang berfungsi dengan baik.',
		'Memastikan jaringan internet dalam kondisi stabil.',
		'Akses tautan melalui browser Google Chrome.',
		'Berikan akses kepada kamera dan mic pada saat tes berlangsung.',
		'Harap tetap berada di dalam browser selama tes berlangsung dan tidak membuka tab atau aplikasi lain hingga tes berakhir.',
		'Mohon untuk tidak login akun psikotes berulang kali, dan tidak melakukan refresh dalam pengerjaan dan submit jawaban',
	];

	public string $sentAt;
	public ?string $tanggalAwal;
	public ?string $tanggalAkhir;
	public ?string $url;
	public array $instructions = self::INSTRUCTIONS;

	/**
	 * @param string      $email        The participant's login (also used in the greeting).
	 * @param string      $password     The decrypted psikotes password.
	 * @param string|null $tanggalAwal  The batch's start (the dates are shown only when there is an end).
	 * @param string|null $tanggalAkhir The batch's end.
	 */
	public function __construct(
		public string $email,
		public string $password,
		?string $tanggalAwal,
		?string $tanggalAkhir,
	) {
		$this->sentAt = self::formatDate(now());
		$this->tanggalAwal = $tanggalAwal ? self::formatDate($tanggalAwal) : null;
		$this->tanggalAkhir = $tanggalAkhir ? self::formatDate($tanggalAkhir) : null;
		$this->url = config('recruitment.psikotes_url');
	}

	/** The date format of the other candidate emails, e.g. "Minggu, 25 Oktober 2026 pukul 08:00 WIB". */
	private static function formatDate($value): string
	{
		return Carbon::parse($value)->locale('id')->translatedFormat('l, d F Y \p\u\k\u\l H:i') . ' WIB';
	}

	public function envelope(): Envelope
	{
		return new Envelope(subject: 'Undangan Psikotes – Proses Rekrutmen First Resources');
	}

	public function content(): Content
	{
		return new Content(view: 'emails.psikotes-invitation');
	}
}
