<?php

declare(strict_types=1);

use App\Domain\VendorSync\Data\MappingResult;
use App\Domain\VendorSync\Data\RawRecord;
use App\Domain\VendorSync\Import\DraftReason;
use Tests\Support\VendorSync;

/*
 * The Stanley mapper (code ST). `vendorsync.stanley.styles` is the real, hand-authored config (one-off, fixed, 23 styles:
 * docs/vendorsync.md, Stanley), not a test double: these tests use three real entries from it (Michigan, Huntsville
 * Trousers, Internal Knee Pads) and synthetic colour and size rows, never a real vendor file.
 */

beforeEach(function (): void {
    VendorSync::boot();
    config()->set('vendorsync.markup', '1.5');
    config()->set('vendorsync.vendors.ST.markup', null);
});

/**
 * One colour row of a style's payload, as `StanleySource` builds it.
 *
 * @param  list<array{code: string, size: ?string, ean: string}>  $sizes
 * @return array<string, mixed>
 */
function stColour(string $code, string $colourCode, string $name, string $cost, string $safetyRating = '', array $sizes = []): array
{
    return [
        'style' => explode('-', $code)[0],
        'code' => $code,
        'colourCode' => $colourCode,
        'name' => $name,
        'safetyRating' => $safetyRating,
        'cost' => $cost,
        'sizes' => $sizes,
    ];
}

function stSize(string $code, ?string $size, string $ean): array
{
    return ['code' => $code, 'size' => $size, 'ean' => $ean];
}

function mapSt(string $externalId, array $colours): MappingResult
{
    return app('vendorsync.mapper.ST')->map(new RawRecord($externalId, ['colours' => $colours]));
}

function stHasMessage(MappingResult $result, string $fragment): bool
{
    return collect($result->messages)->contains(fn (string $message): bool => str_contains($message, $fragment));
}

describe('a safety boot style (Michigan, STA20087)', function (): void {
    function michiganColours(): array
    {
        return [
            stColour('STA20087-179', '179', 'Stanley Michigan S7 Stone', '45.49', 'S7 FO HRO LG SC SR', [
                stSize('STA20087-179-7', '7', '5061060829135'),
                stSize('STA20087-179-8', '8', '5061060829142'),
            ]),
            stColour('STA20087-101', '101', 'Stanley Michigan S7 Black', '45.49', 'S7 FO HRO LG SC SR', [
                stSize('STA20087-101-7', '7', '5061060829074'),
            ]),
        ];
    }

    it('maps the style config, safety class, features and tax class for a boot', function (): void {
        $result = mapSt('STA20087', michiganColours());
        $p = $result->product;

        expect($result->error)->toBeNull()
            ->and($p->label)->toBe('Michigan [STA20087]')
            ->and($p->brand)->toBe('Stanley')
            ->and($p->productType)->toBe('safety-footwear')
            ->and($p->collections)->toBe(['safety-boots'])
            ->and($p->safetyClass)->toBe('S7')
            ->and($p->features)->toBe(['FO', 'HRO', 'LG', 'SC', 'SR'])
            ->and($p->toecap)->toBe('Steel')
            ->and($p->draftReasons)->toBe([]);

        foreach ($p->variants as $variant) {
            expect($variant->taxClass)->toBe('zero-protective')
                ->and($variant->sizeOptionHandle)->toBe('shoe_size')
                ->and($variant->vendorStock)->toBe(10);
        }
    });

    it('prices from cost x markup, with no compare price', function (): void {
        $variant = mapSt('STA20087', michiganColours())->product->variants[0];

        // 45.49 x 1.5 = 68.235, rounded half up to the penny.
        expect($variant->costPrice)->toBe(4549)
            ->and($variant->price)->toBe(6824)
            ->and($variant->comparePrice)->toBeNull()
            ->and($variant->sellable)->toBeTrue();
    });

    it('keeps the SKU, EAN and vendor sizes from the colour and size rows', function (): void {
        $p = mapSt('STA20087', michiganColours())->product;

        expect($p->variants)->toHaveCount(3);

        $stone7 = $p->variants[0];

        expect($stone7->sku)->toBe('ST-STA20087-179-7')
            ->and($stone7->vendorSku)->toBe('STA20087-179-7')
            ->and($stone7->ean)->toBe('5061060829135')
            ->and($stone7->colour)->toBe('Stone')
            ->and($stone7->shoeSize)->toBe('7');
    });

    it('builds a main image plus details per colour, in order, from images_base', function (): void {
        $p = mapSt('STA20087', michiganColours())->product;

        $stone = array_values(array_filter($p->images, fn ($image) => $image->colour === 'Stone'));
        $black = array_values(array_filter($p->images, fn ($image) => $image->colour === 'Black'));

        expect($p->images)->toHaveCount(count($stone) + count($black))
            ->and($stone[0]->role)->toBe('main')
            ->and($stone[0]->url)->toContain('sta20087-stone-01.jpg')
            ->and($stone[1]->role)->toBe('detail')
            ->and($stone[1]->url)->toContain('sta20087-stone-02.jpg')
            ->and($black[0]->role)->toBe('main')
            ->and($black[0]->url)->toContain('sta20087-black-01.jpg')
            ->and($black[1]->role)->toBe('detail');
    });

    it('drafts no_image when the mapper has no image for any colour', function (): void {
        config()->set('vendorsync.stanley.styles.STA20087.images', []);

        expect(mapSt('STA20087', michiganColours())->product->draftReasons)->toBe([DraftReason::NO_IMAGE]);
    });

    it('reports and skips a colour code the vendor map does not have', function (): void {
        $colours = michiganColours();
        $colours[1]['colourCode'] = '999';

        $result = mapSt('STA20087', $colours);

        expect($result->product->variants)->toHaveCount(2)
            ->and(stHasMessage($result, 'no colour'))->toBeTrue();
    });

    it('drafts no_sellable_price when every colour is uncostable', function (): void {
        $colours = michiganColours();
        $colours[0]['cost'] = '';
        $colours[1]['cost'] = '';

        $result = mapSt('STA20087', $colours);

        expect($result->product->draftReasons)->toContain(DraftReason::NO_SELLABLE_PRICE)
            ->and($result->product->variants)->toBe([]);
    });

    it('stores only a plausible barcode as the EAN', function (): void {
        $colours = michiganColours();
        $colours[0]['sizes'][0]['ean'] = 'not-a-barcode';

        expect(mapSt('STA20087', $colours)->product->variants[0]->ean)->toBeNull();
    });
});

describe('a garment style (Huntsville Trousers, STW40008)', function (): void {
    it('sizes on the garment scale, standard rate, no safety class', function (): void {
        $p = mapSt('STW40008', [
            stColour('STW40008-001', '001', 'Huntsville Trousers Black', '14.58', '', [
                stSize('STW40008-001-3029', '30/29', '5055160074007'),
                stSize('STW40008-001-3229', '32/29', '5055160074014'),
            ]),
        ])->product;

        expect($p->name)->toBe('Huntsville Trousers')
            ->and($p->collections)->toBe(['trousers-shorts'])
            ->and($p->productType)->toBe('workwear')
            ->and($p->safetyClass)->toBeNull()
            ->and($p->features)->toBe([])
            ->and($p->toecap)->toBeNull()
            ->and($p->variants[0]->sizeOptionHandle)->toBe('garment_size')
            ->and($p->variants[0]->shoeSize)->toBe('30/29')
            ->and($p->variants[0]->taxClass)->toBe('standard');
    });
});

describe('a one-size accessory (Internal Knee Pads, STW40009)', function (): void {
    it('is sold as a single One Size variant from a sizeless colour row', function (): void {
        $p = mapSt('STW40009', [
            stColour('STW40009-001', '001', 'Stanley Internal Knee Pads Black', '4.68', '', [
                stSize('STW40009-001', null, '5055160053880'),
            ]),
        ])->product;

        expect($p->productType)->toBe('ppe')
            ->and($p->collections)->toBe(['other-ppe'])
            ->and($p->variants)->toHaveCount(1)
            ->and($p->variants[0]->shoeSize)->toBe('One Size')
            ->and($p->variants[0]->sku)->toBe('ST-STW40009-001');
    });
});

describe('a style not in the Stanley style list', function (): void {
    it('is drafted unmapped_category, never guessed into a collection', function (): void {
        $result = mapSt('STX99999', [
            stColour('STX99999-001', '001', 'Some Unknown Style Black', '10.00'),
        ]);

        expect($result->product->draftReasons)->toContain(DraftReason::UNMAPPED_CATEGORY)
            ->and($result->product->collections)->toBe([]);
    });
});
