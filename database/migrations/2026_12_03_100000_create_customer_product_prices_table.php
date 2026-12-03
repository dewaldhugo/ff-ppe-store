<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A price agreed for one customer on one product (admin: Client prices). It replaces the listing price of every variant of the
        // product for that customer, higher or lower, ex VAT in pence like every stored price. One row for each customer and product.
        // Rows go when the customer or the product is deleted for good. Owned by the storefront.
        Schema::create('customer_product_prices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_id')->constrained('lunar_customers')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('lunar_products')->cascadeOnDelete();
            $table->unsignedInteger('price');
            $table->timestamps();

            $table->unique(['customer_id', 'product_id']);
            $table->index('product_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_product_prices');
    }
};
