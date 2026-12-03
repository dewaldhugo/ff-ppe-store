<?php

declare(strict_types=1);

namespace App\Domain\VendorSync\Normalisers;

use App\Domain\VendorSync\Models\VendorMarkup;
use Illuminate\Database\QueryException;

/**
 * The markups set in the admin, one per vendor code. One query for all of them, kept for the life of the container (a run, a request),
 * and dropped whenever a markup is saved or deleted. A database that has no table yet (before the migration) has none set.
 */
final class VendorMarkups
{
    /** @var ?array<string, string> */
    private ?array $stored = null;

    /** The markup set for a vendor, as a decimal string, or null when none is set (the default applies). A vendor's row with no markup is not set. */
    public function stored(string $vendorCode): ?string
    {
        return $this->all()[strtoupper($vendorCode)] ?? null;
    }

    public function flush(): void
    {
        $this->stored = null;
    }

    /** @return array<string, string> */
    private function all(): array
    {
        if ($this->stored !== null) {
            return $this->stored;
        }

        try {
            return $this->stored = VendorMarkup::query()->whereNotNull('markup')->pluck('markup', 'vendor_code')
                ->map(fn (mixed $markup): string => (string) $markup)
                ->all();
        } catch (QueryException) {
            return $this->stored = [];
        }
    }
}
