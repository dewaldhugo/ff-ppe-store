<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The storefront's own meta title and description for a product. App\Domain\Catalogue\Seo\ProductSeoMetaSync
        // (scheduled hourly) creates one row per product the first time it sees it with none, then leaves it alone:
        // descriptions rarely change, so re-generating on every sync would just overwrite a staff override.
        // meta_title/meta_description are the override (null means use the generated tags below). generated_title/
        // generated_description are what the algorithm produced when the row was created, kept so staff can see
        // what the page currently shows. needs_review is set when the generated tags did not pass the acceptability
        // check (too short, cut for length, or no short description to draw from) and there is no override yet.
        Schema::create('product_seo_meta', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->unique()->constrained('lunar_products')->cascadeOnDelete();
            $table->string('generated_title');
            $table->string('generated_description')->nullable();
            $table->string('meta_title')->nullable();
            $table->string('meta_description')->nullable();
            $table->boolean('needs_review')->default(false);
            $table->string('review_reason')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_seo_meta');
    }
};
