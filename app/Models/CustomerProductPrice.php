<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Lunar\Models\Customer;
use Lunar\Models\Product;

/**
 * A price agreed for one customer on one product (admin: Client prices). It replaces the listing price of every variant of the
 * product for that customer, ex VAT, in pence. App\Domain\Pricing\CustomerPrices reads it.
 *
 * @property int $id
 * @property int $customer_id
 * @property int $product_id
 * @property int $price Pence, ex VAT.
 */
final class CustomerProductPrice extends Model
{
    protected $fillable = ['customer_id', 'product_id', 'price'];

    protected function casts(): array
    {
        return ['price' => 'integer'];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
