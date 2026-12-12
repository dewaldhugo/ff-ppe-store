<?php

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * A speculative job application from the Careers and Partnerships page, sent to the store with the CV (and the cover letter, when
 * one was sent) attached. Replying goes to the applicant. Sent at once, not queued, so the uploaded files are still there.
 */
final class CareersApplicationReceived extends Mailable
{
    /**
     * @param  list<array{path: string, name: string, mime: ?string}>  $files  The uploaded files to attach.
     */
    public function __construct(
        public readonly string $name,
        public readonly string $email,
        public readonly ?string $phone,
        public readonly string $details,
        public readonly array $files = [],
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            // Newlines are stripped so a crafted name cannot add mail headers.
            subject: 'Speculative application: '.trim((string) preg_replace('/\s+/', ' ', $this->name)),
            replyTo: [new Address($this->email, trim((string) preg_replace('/\s+/', ' ', $this->name)))],
        );
    }

    public function content(): Content
    {
        return new Content(text: 'mail.careers-application-received');
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        return array_map(
            fn (array $file): Attachment => Attachment::fromPath($file['path'])->as($file['name'])->withMime($file['mime'] ?? 'application/octet-stream'),
            $this->files,
        );
    }
}
