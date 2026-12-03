<?php

declare(strict_types=1);

namespace App\Domain\VendorSync\Import;

use App\Support\Queues;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Reprices one vendor's catalogue at its current markup (VendorRepricer), queued so the admin page answers at once. A long vendor takes
 * a minute or two: the prices are rewritten in chunks and the products reindexed in batches.
 */
final class RepriceVendorJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $timeout = 600;

    public int $tries = 1;

    public function __construct(public readonly string $vendorCode)
    {
        $this->onQueue(Queues::DEFAULT);
    }

    public function handle(VendorRepricer $repricer): void
    {
        $repricer->run($this->vendorCode);
    }
}
