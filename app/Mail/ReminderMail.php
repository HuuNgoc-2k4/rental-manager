<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class ReminderMail extends Mailable
{
    /**
     * @param string $subjectLine
     * @param string $recipientName
     * @param string $body
     */
    public function __construct(
        public string $subjectLine,
        public string $recipientName,
        public string $body
    ) {}

    /**
     * @return Envelope
     */
    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine);
    }

    /**
     * @return Content
     */
    public function content(): Content
    {
        return new Content(text: 'emails.reminder');
    }
}
