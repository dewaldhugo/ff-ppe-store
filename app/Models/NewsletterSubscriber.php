<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * An email address from the newsletter sign-up in the footer. Captured only for now: nothing is sent to it yet, and the sign-up
 * is not confirmed by email. The address is kept in lower case and is unique.
 *
 * @property string $email
 */
final class NewsletterSubscriber extends Model
{
    protected $fillable = ['email'];
}
