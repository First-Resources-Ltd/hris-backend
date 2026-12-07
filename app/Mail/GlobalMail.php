<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Queue\SerializesModels;

class GlobalMail extends Mailable
{
    use Queueable, SerializesModels;

    public $data;
    public $date;
    public $datetime;
    public $datetime_full;
    public $views;
    public $cc;
    public $bcc;
    public $subject;

    /**
     * Create a new message instance.
     *
     * @return void
     */
    public function __construct($data)
    {
        $this->data = $data;
        $this->date = date('d F Y');
        $this->datetime = date('d F Y H:i:s');
        $this->datetime_full = date('l d F Y H:i:s');
        $this->views = $data['views'];
        $this->cc = [];
        $this->bcc = [];
        $this->subject = $data['subject'];
    }

    /**
     * Get the message envelope.
     *
     * @return \Illuminate\Mail\Mailables\Envelope
     */
    // public function envelope()
    // {
    //     return new Envelope(
    //         // cc: $this->cc,
    //         // bcc: $this->bcc,
    //         subject: $this->subject,
    //     );
    // }

    /**
     * Get the message content definition.
     *
     * @return \Illuminate\Mail\Mailables\Content
     */
    public function content()
    {
        return new Content(
            $this->views
        );
    }

    /**
     * Get the attachments for the message.
     *
     * @return array
     */
    public function attachments()
    {
        $attachments = [];
        if (isset($this->data['attachment'])) {
            if (count($this->data['attachment']) > 0) {
                foreach ($this->data['attachment'] as $path) {
                    array_push($attachments, Attachment::fromPath($path));
                }
            }
        }
        return $attachments;
    }
}
