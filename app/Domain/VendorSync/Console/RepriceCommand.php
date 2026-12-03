<?php

declare(strict_types=1);

namespace App\Domain\VendorSync\Console;

use App\Domain\VendorSync\Import\VendorRepricer;
use Illuminate\Console\Command;

final class RepriceCommand extends Command
{
    protected $signature = 'vendorsync:reprice {vendor : Vendor code (SJ, FS, BS)} {--dry-run : Count what would change, write nothing}';

    protected $description = "Reprice a vendor's listing prices from the stored cost at its current markup (set in the admin)";

    public function handle(VendorRepricer $repricer): int
    {
        $result = $repricer->run((string) $this->argument('vendor'), (bool) $this->option('dry-run'));

        $this->line($result['vendor'].' at markup '.$result['markup'].($this->option('dry-run') ? ' (dry run, nothing written)' : ''));
        $this->table(['variants priced', 'changed', 'unchanged', 'products'], [[
            $result['variants'], $result['changed'], $result['unchanged'], $result['products'],
        ]]);

        return self::SUCCESS;
    }
}
