<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The About page, edited in the admin (Website Content, About page): the page heading and the text, written in Markdown. One row
 * at most: App\Domain\Content\AboutContent reads it and falls back to its standard words while there is none.
 *
 * @property int $id
 * @property string $heading
 * @property string $body
 */
final class AboutPageContent extends Model
{
    protected $fillable = ['heading', 'body'];
}
