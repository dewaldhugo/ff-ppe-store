<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The link under a home video was a route name (60 characters). It is now free text: a route name, a path such as
        // /shop/safety-footwear, or a full web address, so the column needs room for an address.
        Schema::table('home_videos', function (Blueprint $table): void {
            $table->string('link_route', 500)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('home_videos', function (Blueprint $table): void {
            $table->string('link_route', 60)->nullable()->change();
        });
    }
};
