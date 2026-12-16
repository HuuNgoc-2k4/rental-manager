<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class ReminderMail extends Mailable
{
    /**
     * @param string $subjectLine
     * @param string $recipientName
     * @param string $body
     * @param array{content: string, file_name: string}|null $pdf Phiếu thu đính kèm
     */
    public function __construct(
        public string $subjectLine,
        public string $recipientName,
        public string $body,
        public ?array $pdf = null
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

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        return $this->pdf
            ? [Attachment::fromData(fn () => $this->pdf['content'], $this->pdf['file_name'])->withMime('application/pdf')]
            : [];
    }
}
