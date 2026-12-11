<?php

declare(strict_types=1);

use App\Admin\Resources\ProductSeoMetaResource;
use App\Admin\Resources\ProductSeoMetaResource\Pages\ListProductSeoMeta;
use App\Models\ProductSeoMeta;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Lunar\Admin\Models\Staff;
use Lunar\Models\Product;

function seoAdmin(array $permissions = [], bool $admin = true): Staff
{
    $staff = Staff::factory()->create(['admin' => $admin]);

    foreach ($permissions as $permission) {
        $staff->givePermissionTo($permission);
    }

    test()->actingAs($staff, 'staff');
    Filament::setCurrentPanel(Filament::getPanel('lunar'));

    return $staff;
}

it('is for staff who manage products, and sits under Catalog', function (): void {
    seoAdmin(admin: false);

    expect(ProductSeoMetaResource::canViewAny())->toBeFalse();
    $this->get(ProductSeoMetaResource::getUrl('index'))->assertForbidden();

    seoAdmin(['catalog:manage-products'], admin: false);

    expect(ProductSeoMetaResource::canViewAny())->toBeTrue();
    $this->get(ProductSeoMetaResource::getUrl('index'))->assertOk();

    expect(ProductSeoMetaResource::getNavigationGroup())->toBe(__('lunarpanel::global.sections.catalog'));
});

it('lists a product with its generated tags, flagged when they did not pass the acceptability check', function (): void {
    seoAdmin();

    ProductSeoMeta::query()->create([
        'product_id' => Product::query()->first()->id,
        'generated_title' => 'Generated title for the row',
        'generated_description' => null,
        'needs_review' => true,
        'review_reason' => 'no_description',
    ]);

    $this->get(ProductSeoMetaResource::getUrl('index'))
        ->assertOk()
        ->assertSee('Generated title for the row')
        ->assertSee('No short description to draw from');
});

it('shows a flagged row as Resolved once an override is set, instead of the original reason', function (): void {
    seoAdmin();

    $row = ProductSeoMeta::query()->create([
        'product_id' => Product::query()->first()->id,
        'generated_title' => 'Generated title',
        'generated_description' => null,
        'needs_review' => true,
        'review_reason' => 'no_description',
    ]);

    $this->get(ProductSeoMetaResource::getUrl('index'))->assertOk()->assertSee('No short description to draw from');

    $row->update(['meta_description' => 'Hand-written description.']);

    $this->get(ProductSeoMetaResource::getUrl('index'))
        ->assertOk()
        ->assertSee('Resolved')
        ->assertDontSee('No short description to draw from');
});

it('saves an override through the edit action, and clearing both fields goes back to the generated tags', function (): void {
    seoAdmin();

    $row = ProductSeoMeta::query()->create([
        'product_id' => Product::query()->first()->id,
        'generated_title' => 'Generated title',
        'generated_description' => 'Generated description.',
    ]);

    Livewire::test(ListProductSeoMeta::class)
        ->callTableAction('editOverride', $row, data: ['meta_title' => 'Hand-written title', 'meta_description' => 'Hand-written description.'])
        ->assertHasNoTableActionErrors();

    expect($row->fresh()->meta_title)->toBe('Hand-written title')
        ->and($row->fresh()->meta_description)->toBe('Hand-written description.');

    Livewire::test(ListProductSeoMeta::class)
        ->callTableAction('editOverride', $row, data: ['meta_title' => '', 'meta_description' => ''])
        ->assertHasNoTableActionErrors();

    expect($row->fresh()->meta_title)->toBeNull()->and($row->fresh()->meta_description)->toBeNull();
});

it('refuses create, edit and delete: rows come only from catalogue:generate-seo-meta', function (): void {
    $row = ProductSeoMeta::query()->create([
        'product_id' => Product::query()->first()->id,
        'generated_title' => 'Generated title',
    ]);

    expect(ProductSeoMetaResource::canCreate())->toBeFalse()
        ->and(ProductSeoMetaResource::canEdit($row))->toBeFalse()
        ->and(ProductSeoMetaResource::canDelete($row))->toBeFalse()
        ->and(ProductSeoMetaResource::canDeleteAny())->toBeFalse();
});
