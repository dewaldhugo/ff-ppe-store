<?php

declare(strict_types=1);

namespace App\Admin\Resources\NewsletterSubscriberResource\Pages;

use App\Admin\Resources\NewsletterSubscriberResource;
use App\Models\NewsletterSubscriber;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ListNewsletterSubscribers extends ListRecords
{
    protected static string $resource = NewsletterSubscriberResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('download')
                ->label('Download CSV')
                ->icon('heroicon-o-arrow-down-tray')
                ->action(fn (): StreamedResponse => $this->download()),
        ];
    }

    /** Every address with the day it signed up, oldest first, as a CSV file. */
    private function download(): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['email', 'signed_up']);

            NewsletterSubscriber::query()->orderBy('id')->each(function (NewsletterSubscriber $row) use ($out): void {
                fputcsv($out, [$row->email, $row->created_at?->format('Y-m-d H:i:s')]);
            });

            fclose($out);
        }, 'newsletter-sign-ups-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
