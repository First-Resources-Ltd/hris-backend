<?php

namespace App\Recruitment\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * The recruitment emails to candidates, in First Resources' layout (emails.recruitment). Based on api-employee-self-service's
 * ESSEmail; the same class lives in api-recruitment-login. Sent inside the request: a caller catches and logs a failure.
 */
class RecruitmentEmail extends Mailable
{
	use Queueable, SerializesModels;

	/**
	 * @param string      $body            Message text (line breaks kept; **text** is shown bold).
	 * @param string|null $subjectLine     Subject and title; defaults to "Portal Rekrutmen First Resources".
	 * @param string|null $recipientName   Name in the greeting ("Halo {name},").
	 * @param array       $details         Label => value rows shown in a table, e.g. ['Email' => '...', 'Password' => '...'].
	 * @param string|null $actionUrl       Optional button link (also shown as text under the button).
	 * @param string|null $actionText      Button label (default "Buka Portal").
	 * @param array       $attachmentFiles Optional files: a path, ['path' => '...', 'name' => 'display.pdf'], or a file made in
	 *                                     memory: ['data' => '...', 'name' => 'interview.ics', 'mime' => 'text/calendar'].
	 * @param string|null $outro           Optional text after the details (same **bold** markup as $body).
	 * @param array|null  $contact         Optional contact shown before the closing and used as reply-to: ['nama' => ..., 'email' => ...].
	 */
	public function __construct(
		public string $body,
		public ?string $subjectLine = null,
		public ?string $recipientName = null,
		public array $details = [],
		public ?string $actionUrl = null,
		public ?string $actionText = null,
		public array $attachmentFiles = [],
		public ?string $outro = null,
		public ?array $contact = null,
	) {
		//
	}

	public function envelope(): Envelope
	{
		$replyTo = filter_var($this->contact['email'] ?? null, FILTER_VALIDATE_EMAIL) ? [new Address($this->contact['email'], $this->contact['nama'] ?? null)] : [];

		return new Envelope(subject: $this->subjectLine ?: 'Portal Rekrutmen First Resources', replyTo: $replyTo);
	}

	public function content(): Content
	{
		return new Content(view: 'emails.recruitment');
	}

	/** @return array<int, Attachment> */
	public function attachments(): array
	{
		return collect($this->attachmentFiles)->map(function ($file) {
			if (is_array($file) && array_key_exists('data', $file)) {
				return Attachment::fromData(fn() => $file['data'], $file['name'])->withMime($file['mime'] ?? 'application/octet-stream');
			}
			$attachment = Attachment::fromPath(is_array($file) ? $file['path'] : $file);
			if (is_array($file) && !empty($file['name'])) $attachment->as($file['name']);

			return $attachment;
		})->all();
	}
}
