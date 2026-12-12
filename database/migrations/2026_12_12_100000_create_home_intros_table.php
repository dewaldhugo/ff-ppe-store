<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The heading and text under the home page hero, edited in the admin (Website Content, Home intro). At most one row. While
        // there is none the words in config/homepage.php (`intro`) are used. Owned by the storefront.
        Schema::create('home_intros', function (Blueprint $table): void {
            $table->id();
            $table->string('heading', 200);
            $table->text('body')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('home_intros');
    }
};
