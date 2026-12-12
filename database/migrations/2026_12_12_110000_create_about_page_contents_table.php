<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The About page, edited in the admin (Website Content, About page): the page heading and the text, written in Markdown.
        // At most one row. While there is none the standard words of App\Domain\Content\AboutContent are shown. Owned by the
        // storefront.
        Schema::create('about_page_contents', function (Blueprint $table): void {
            $table->id();
            $table->string('heading', 200);
            $table->text('body');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('about_page_contents');
    }
};
