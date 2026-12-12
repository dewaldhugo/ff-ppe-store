<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The heading and text under the home page hero, edited in the admin (Website Content, Home intro). One row at most:
 * App\Domain\Catalogue\Home\HomeIntroContent reads it, and falls back to config/homepage.php while there is none. The text is
 * plain; a blank line starts a new paragraph.
 *
 * @property int $id
 * @property string $heading
 * @property ?string $body
 */
final class HomeIntro extends Model
{
    protected $fillable = ['heading', 'body'];
}
