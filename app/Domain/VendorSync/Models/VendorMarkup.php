<?php

declare(strict_types=1);

namespace App\Domain\VendorSync\Models;

use App\Domain\VendorSync\Normalisers\VendorMarkups;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The markup set for one vendor in the admin (Sales, Vendor markups). App\Domain\VendorSync\Normalisers\VendorMarkups reads it.
 *
 * @property string $vendor_code
 * @property string $name
 * @property ?string $markup Two decimals, for example "1.50". Null: none set, the default applies.
 * @property ?string $applied_markup The markup the current listing prices were last worked out with.
 * @property ?Carbon $applied_at
 */
final class VendorMarkup extends Model
{
    protected $table = 'vendor_markups';

    protected $fillable = ['vendor_code', 'name', 'markup', 'applied_markup', 'applied_at'];

    protected function casts(): array
    {
        return ['applied_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        self::saved(fn () => app(VendorMarkups::class)->flush());
        self::deleted(fn () => app(VendorMarkups::class)->flush());
    }
}
