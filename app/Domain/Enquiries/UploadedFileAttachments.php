<?php

declare(strict_types=1);

namespace App\Domain\Enquiries;

use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * Turns the files a visitor uploaded on a form into the list a mailable attaches. The name the file is sent under is the visitor's
 * own, cleaned: no folder part, no control characters or anything outside letters, digits, dot, dash, underscore and space.
 */
final class UploadedFileAttachments
{
    /**
     * @param  list<?TemporaryUploadedFile>  $files  Files that were not uploaded are null and skipped.
     * @return list<array{path: string, name: string, mime: ?string}>
     */
    public static function from(array $files): array
    {
        $attachments = [];

        foreach ($files as $file) {
            if (! $file instanceof TemporaryUploadedFile) {
                continue;
            }

            $attachments[] = [
                'path' => (string) $file->getRealPath(),
                'name' => self::safeName($file->getClientOriginalName()),
                'mime' => $file->getMimeType() ?: null,
            ];
        }

        return $attachments;
    }

    public static function safeName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = trim((string) preg_replace('/[^A-Za-z0-9._ -]+/', '_', $name));

        return $name === '' ? 'attachment' : mb_substr($name, -100);
    }
}
