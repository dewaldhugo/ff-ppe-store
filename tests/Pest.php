<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    // The public disk is storage/app/public, which on a developer's machine holds real files (the home hero clips, for one) that
    // change what a page renders. Every test starts with an empty one, so the result is the same on every machine.
    ->beforeEach(fn () => Storage::fake('public'))
    ->in('Feature');
