<?php

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * A channel partner application from the Careers and Partnerships page, sent to the store with the CV attached when one was sent.
 * Replying goes to the applicant. Sent at once, not queued, so the uploaded file is still there.
 */
final class ChannelPartnerApplicationReceived extends Mailable
{
    /**
     * @param  list<array{path: string, name: string, mime: ?string}>  $files  The uploaded files to attach.
     */
    public function __construct(
        public readonly string $name,
        public readonly string $email,
        public readonly ?string $phone,
        public readonly string $territory,
        public readonly string $occupation,
        public readonly string $networks,
        public readonly string $experience,
        public readonly ?string $linkedin,
        public readonly string $introduction,
        public readonly array $files = [],
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Channel partner application: '.trim((string) preg_replace('/\s+/', ' ', $this->name)),
            replyTo: [new Address($this->email, trim((string) preg_replace('/\s+/', ' ', $this->name)))],
        );
    }

    public function content(): Content
    {
        return new Content(text: 'mail.channel-partner-application-received');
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
