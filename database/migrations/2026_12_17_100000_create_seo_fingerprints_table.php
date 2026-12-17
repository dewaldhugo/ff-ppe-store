<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What a searcher can see of a page (name, description, brand, prices, availability, pictures, options), as a hash,
        // and the last time that hash changed. It feeds the sitemap's <lastmod>, which cannot use `updated_at`: the vendor
        // import touches every row on every run. A table of its own, keyed by morph type and id, so no Lunar table gains a
        // column (Lunar owns those, and an import may write to them directly). Written by `seo:fingerprint`, never by model
        // events. Owned by the storefront.
        Schema::create('seo_fingerprints', function (Blueprint $table): void {
            $table->id();
            $table->string('fingerprintable_type', 100);
            $table->unsignedBigInteger('fingerprintable_id');
            $table->char('content_hash', 64)->nullable();
            $table->timestamp('content_modified_at')->nullable()->index();
            $table->timestamps();

            $table->unique(['fingerprintable_type', 'fingerprintable_id'], 'seo_fingerprints_element_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seo_fingerprints');
    }
};
