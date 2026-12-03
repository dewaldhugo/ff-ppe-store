<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The markup of each vendor, set in the admin (Sales, Vendor markups). Listing price ex VAT = vendor cost x markup.
        // `applied_markup` is the markup the current listing prices were last worked out with, so the admin can see when the prices are
        // behind the setting. Owned by the ingestion module.
        Schema::create('vendor_markups', function (Blueprint $table): void {
            $table->id();
            $table->string('vendor_code', 16)->unique();
            $table->string('name');
            // Null: no markup set yet, the default (config vendorsync.markup, 1.5) applies.
            $table->decimal('markup', 4, 2)->nullable();
            $table->decimal('applied_markup', 4, 2)->nullable();
            $table->timestamp('applied_at')->nullable();
            $table->timestamps();
        });

        // The three vendors, with no markup set (the default applies). A new vendor gets a row of its own here when it is added.
        $now = now();

        DB::table('vendor_markups')->insert(array_map(
            fn (array $vendor): array => $vendor + ['markup' => null, 'created_at' => $now, 'updated_at' => $now],
            [
                ['vendor_code' => 'SJ', 'name' => 'Safety Jogger'],
                ['vendor_code' => 'FS', 'name' => 'Footsure'],
                ['vendor_code' => 'BS', 'name' => 'Beeswift'],
            ],
        ));
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_markups');
    }
};
