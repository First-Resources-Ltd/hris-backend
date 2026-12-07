<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;

class DinasNotificationEmail extends Mailable
{
    public function __construct(public string $title, public string $messageText)
    {
    }

    public function build(): static
    {
        return $this->subject($this->title)->text('emails.dinas-notification');
    }
}
