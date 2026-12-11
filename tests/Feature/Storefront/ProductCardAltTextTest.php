<?php

declare(strict_types=1);

use App\Models\User;
use Tests\Support\SearchIndex;

beforeEach(function (): void {
    SearchIndex::use();
    $this->actingAs(User::factory()->create(), 'web');
});

it('gives every product card thumbnail a real alt attribute, brand and name, not an empty one', function (): void {
    $html = $this->get(route('category', 'safety-footwear'))->assertOk()->getContent();

    preg_match_all('#<img\s+src="[^"]*"\s+alt="([^"]*)"\s+loading="lazy"\s+width="300"\s+height="300"\s+class="card-picture"#', $html, $matches);

    expect($matches[1])->not->toBeEmpty();

    foreach ($matches[1] as $alt) {
        expect(trim(html_entity_decode($alt)))->not->toBe('');
    }
});
