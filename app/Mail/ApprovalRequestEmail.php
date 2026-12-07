<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

// Asks an approver to decide. Same look as ESSEmail; the two buttons are personal one-time links (see ApprovalEmailService).
class ApprovalRequestEmail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param string      $subjectLine   e.g. "Approval needed: Business Trip".
     * @param string      $body          One line about who asks what; **text** is shown bold blue.
     * @param string|null $recipientName Name used in the greeting.
     * @param array       $details       label => value rows of the details table.
     * @param string      $approveUrl    One-tap approve link (applies the approval when opened).
     * @param string      $rejectUrl     Opens a page that asks for the rejection reason.
     * @param string|null $viewUrl       "View full details" link, left out when empty.
     * @param string      $expiresText   e.g. "6 Nov 2026 14:30".
     */
    public function __construct(
        public string $subjectLine,
        public string $body,
        public ?string $recipientName,
        public array $details,
        public string $approveUrl,
        public string $rejectUrl,
        public ?string $viewUrl,
        public string $expiresText,
    ) {
        //
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.approval_request');
    }
}
