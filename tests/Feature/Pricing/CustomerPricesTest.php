<?php

declare(strict_types=1);

use App\Admin\Resources\CustomerPriceResource;
use App\Admin\Resources\CustomerPriceResource\Pages\CreateCustomerPrice;
use App\Admin\Resources\CustomerPriceResource\Pages\EditCustomerPrice;
use App\Admin\Resources\CustomerPriceResource\Pages\ListCustomerPrices;
use App\Domain\Accounts\EnsureCustomer;
use App\Domain\Pricing\PriceDisplay;
use App\Livewire\Checkout\CheckoutPage;
use App\Mail\OrderPlaced;
use App\Models\CustomerProductPrice;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Lunar\Admin\Models\Staff;
use Lunar\Facades\CartSession;
use Lunar\Models\Cart;
use Lunar\Models\Channel;
use Lunar\Models\Currency;
use Lunar\Models\Customer;
use Lunar\Models\Order;
use Lunar\Models\Product;
use Tests\Support\CatalogueFactory;

// Client prices (admin): a price agreed for one customer on one product replaces the listing price of every variant of the product for
// that customer, higher or lower, ex VAT. It shows on the storefront (PriceDisplay) and is what the cart and the order charge
// (the cart line step ApplyCustomerPrice). Nobody else is affected.

/** A signed-in customer with a Lunar customer behind them. */
function clientBuyer(string $email): array
{
    $user = User::factory()->create(['email' => $email]);
    $customer = app(EnsureCustomer::class)($user);

    return [$user, $customer];
}

/** A published product with two variants at £50.00 ex VAT listing price. */
function clientProduct(string $name = 'Agreed Boot'): Product
{
    return CatalogueFactory::product($name, [['colour' => 'Black', 'size' => '8', 'stock' => 9], ['colour' => 'Black', 'size' => '9', 'stock' => 9]])->load('variants');
}

function agreePrice(Customer $customer, Product $product, int $pence): CustomerProductPrice
{
    return CustomerProductPrice::query()->create(['customer_id' => $customer->id, 'product_id' => $product->id, 'price' => $pence]);
}

/** The unit price in pence the cart charges for a user's line of the variant. */
function cartUnitPrice(User $user, Product $product): int
{
    $cart = Cart::query()->create([
        'currency_id' => Currency::getDefault()->id,
        'channel_id' => Channel::getDefault()->id,
        'user_id' => $user->id,
    ]);

    $cart->lines()->create([
        'purchasable_type' => $product->variants->first()->getMorphClass(),
        'purchasable_id' => $product->variants->first()->id,
        'quantity' => 2,
        'meta' => [],
    ]);

    $cart = $cart->calculate();

    return (int) $cart->lines->first()->unitPrice->value;
}

// --- What a customer sees ---------------------------------------------------------------------------

it('shows the customer their agreed price on every variant of the product, and everyone else the listing price', function (): void {
    [$agreed, $customer] = clientBuyer('agreed@builder.example');
    [$other] = clientBuyer('other@builder.example');
    $product = clientProduct();
    agreePrice($customer, $product, 4250);

    $this->actingAs($agreed, 'web');

    foreach ($product->variants as $variant) {
        expect(app(PriceDisplay::class)->forVariant($variant)->price->value)->toBe(4250);
    }

    // The service is scoped to the request, so a new request is a new instance.
    app()->forgetScopedInstances();
    $this->actingAs($other, 'web');

    expect(app(PriceDisplay::class)->forVariant($product->variants->first())->price->value)->toBe(5000);
});

it('can be higher than the listing price', function (): void {
    [$user, $customer] = clientBuyer('higher@builder.example');
    $product = clientProduct('Dearer Boot');
    agreePrice($customer, $product, 6500);

    $this->actingAs($user, 'web');

    expect(app(PriceDisplay::class)->forVariant($product->variants->first())->price->value)->toBe(6500);
});

it('only changes the product it was agreed for', function (): void {
    [$user, $customer] = clientBuyer('one@builder.example');
    $agreedFor = clientProduct('Agreed Boot');
    $notAgreed = clientProduct('Other Boot');
    agreePrice($customer, $agreedFor, 4000);

    $this->actingAs($user, 'web');

    expect(app(PriceDisplay::class)->forVariant($notAgreed->variants->first())->price->value)->toBe(5000);
});

// --- What the cart and the order charge --------------------------------------------------------------

it('charges the agreed price in the cart, with VAT worked out from it', function (): void {
    [$user, $customer] = clientBuyer('cart@builder.example');
    $product = clientProduct('Cart Agreed Boot');
    agreePrice($customer, $product, 4250);

    $this->actingAs($user, 'web');
    $cart = Cart::query()->create(['currency_id' => Currency::getDefault()->id, 'channel_id' => Channel::getDefault()->id, 'user_id' => $user->id]);
    $cart->lines()->create(['purchasable_type' => $product->variants->first()->getMorphClass(), 'purchasable_id' => $product->variants->first()->id, 'quantity' => 2, 'meta' => []]);
    $line = $cart->calculate()->lines->first();

    expect((int) $line->unitPrice->value)->toBe(4250)
        ->and((int) $line->subTotal->value)->toBe(8500)
        // Standard rated: 20% on the agreed price.
        ->and((int) $line->unitPriceInclTax->value)->toBe(5100);
});

it('charges the listing price to a customer with no agreed price', function (): void {
    [$agreed, $customer] = clientBuyer('has@builder.example');
    [$other] = clientBuyer('none@builder.example');
    $product = clientProduct('Cart Plain Boot');
    agreePrice($customer, $product, 4250);

    expect(cartUnitPrice($other, $product))->toBe(5000);
});

it('follows the cart owner rather than whoever is signed in, so an order completed away from the session keeps the price', function (): void {
    [$owner, $customer] = clientBuyer('owner@builder.example');
    $product = clientProduct('Webhook Boot');
    agreePrice($customer, $product, 4250);

    // Nobody signed in, as when a payment webhook completes the order.
    expect(cartUnitPrice($owner, $product))->toBe(4250);
});

// --- The admin page ----------------------------------------------------------------------------------

function clientPriceAdmin(bool $admin = true): Staff
{
    $staff = Staff::factory()->create(['admin' => $admin]);

    test()->actingAs($staff, 'staff');
    Filament::setCurrentPanel(Filament::getPanel('lunar'));

    return $staff;
}

it('is closed to staff who are not admins', function (): void {
    clientPriceAdmin(admin: false);

    expect(CustomerPriceResource::canViewAny())->toBeFalse();
    $this->get(CustomerPriceResource::getUrl('index'))->assertForbidden();
});

it('is open to admins', function (): void {
    clientPriceAdmin(admin: true);

    expect(CustomerPriceResource::canViewAny())->toBeTrue();
    $this->get(CustomerPriceResource::getUrl('index'))->assertSuccessful();
});

it('shows the current listing price of a product for reference', function (): void {
    $product = clientProduct('Reference Boot');

    expect(CustomerPriceResource::listingPrice($product->id))->toBe('£50.00')
        ->and(CustomerPriceResource::listingPrice(null))->toBeNull();

    // Variants at different prices show the range.
    $product->variants->last()->prices()->update(['price' => 6000]);

    expect(CustomerPriceResource::listingPrice($product->id))->toBe('£50.00 to £60.00');
});

it('adds a client price from the product, the customer and a price in pounds, kept in pence', function (): void {
    clientPriceAdmin();
    [, $customer] = clientBuyer('page@builder.example');
    $product = clientProduct('Page Boot');

    Livewire::test(CreateCustomerPrice::class)
        ->fillForm(['product_id' => $product->id, 'customer_id' => $customer->id, 'price' => '42.50'])
        ->call('create')
        ->assertHasNoFormErrors();

    $row = CustomerProductPrice::query()->sole();

    expect($row->customer_id)->toBe($customer->id)->and($row->product_id)->toBe($product->id)->and($row->price)->toBe(4250);
});

it('shows the stored price in pounds when it is edited, and saves a change in pence', function (): void {
    clientPriceAdmin();
    [, $customer] = clientBuyer('edit@builder.example');
    $product = clientProduct('Edit Boot');
    $row = agreePrice($customer, $product, 4250);

    Livewire::test(EditCustomerPrice::class, ['record' => $row->getKey()])
        ->assertFormSet(['price' => '42.50'])
        ->fillForm(['price' => '39.99'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($row->refresh()->price)->toBe(3999);
});

it('needs all three and a price above nothing', function (): void {
    clientPriceAdmin();

    Livewire::test(CreateCustomerPrice::class)->fillForm(['product_id' => null, 'customer_id' => null, 'price' => null])->call('create')
        ->assertHasFormErrors(['product_id', 'customer_id', 'price']);

    [, $customer] = clientBuyer('zero@builder.example');
    $product = clientProduct('Zero Boot');

    Livewire::test(CreateCustomerPrice::class)
        ->fillForm(['product_id' => $product->id, 'customer_id' => $customer->id, 'price' => '0'])
        ->call('create')
        ->assertHasFormErrors(['price']);
});

it('refuses a second price for the same customer and product', function (): void {
    clientPriceAdmin();
    [, $customer] = clientBuyer('twice@builder.example');
    $product = clientProduct('Twice Boot');
    agreePrice($customer, $product, 4250);

    Livewire::test(CreateCustomerPrice::class)
        ->fillForm(['product_id' => $product->id, 'customer_id' => $customer->id, 'price' => '40.00'])
        ->call('create')
        ->assertHasFormErrors(['customer_id']);

    expect(CustomerProductPrice::query()->count())->toBe(1);
});

it('lists the client prices with the listing price beside them', function (): void {
    clientPriceAdmin();
    [, $customer] = clientBuyer('list@builder.example');
    $product = clientProduct('List Boot');
    $row = agreePrice($customer, $product, 4250);

    Livewire::test(ListCustomerPrices::class)
        ->assertCanSeeTableRecords([$row])
        ->assertSee('£42.50 ex VAT')
        ->assertSee('£50.00 ex VAT');
});

it('goes when the customer or the product is deleted for good', function (): void {
    [, $customer] = clientBuyer('gone@builder.example');
    $product = clientProduct('Gone Boot');
    agreePrice($customer, $product, 4250);

    $product->forceDelete();

    expect(CustomerProductPrice::query()->count())->toBe(0);
});

// --- Everything made from the order -------------------------------------------------------------------

it('carries the agreed price through checkout into the order, its confirmation, the invoice and the staff email', function (): void {
    Mail::fake();
    config()->set('store.order_notification_emails', '');

    $user = User::factory()->withAccountTerms()->create(['name' => 'Jo Builder', 'email' => 'jo@builder.example']);
    $customer = app(EnsureCustomer::class)($user);
    $product = clientProduct('Order Agreed Boot');
    agreePrice($customer, $product, 4250);

    $cart = Cart::query()->create(['currency_id' => Currency::getDefault()->id, 'channel_id' => Channel::getDefault()->id, 'user_id' => $user->id]);
    $cart->lines()->create(['purchasable_type' => $product->variants->first()->getMorphClass(), 'purchasable_id' => $product->variants->first()->id, 'quantity' => 2, 'meta' => []]);
    CartSession::use($cart);

    Livewire::actingAs($user, 'web')->test(CheckoutPage::class)
        ->set('full_name', 'Jo Builder')
        ->set('email', 'jo@builder.example')
        ->set('phone', '020 8289 5858')
        ->set('company_name', 'Builder Ltd')
        ->set('vat_number', 'GB123456789')
        ->set('ship_line_one', '1 High Street')
        ->set('ship_city', 'Bromley')
        ->set('ship_postcode', 'BR5 3QX')
        ->call('placeOrder')
        ->assertHasNoErrors();

    $order = Order::query()->where('user_id', $user->id)->latest('id')->firstOrFail();
    $line = $order->lines->firstWhere('type', 'physical');

    // The order line is made from the cart line: two pairs at the agreed £42.50.
    expect($line->unit_price->value)->toBe(4250)
        ->and($line->sub_total->value)->toBe(8500)
        ->and($order->sub_total->value)->toBeGreaterThanOrEqual(8500);

    // The confirmation page, the customer's invoice and the staff email all read the order, so they show the agreed price.
    $this->actingAs($user, 'web');
    $this->get(route('checkout.complete', $order->reference))->assertOk()->assertSee('£85.00')->assertDontSee('£100.00');
    $this->get(route('account.invoices.show', $order->reference))->assertOk()->assertSee('42.50')->assertSee('85.00');

    $mail = new OrderPlaced($order);

    // The staff email is plain text, so render() is empty: read its text part.
    $mail->assertSeeInText('42.50 each')->assertSeeInText('85.00');
});

it('says "From" only when the variants show different prices to the visitor', function (): void {
    [$user, $customer] = clientBuyer('from@builder.example');
    $product = clientProduct('From Boot');
    $product->variants->last()->prices()->update(['price' => 6000]);
    $product->load('variants.prices');

    $this->actingAs($user, 'web');

    // Listing prices differ: £50.00 and £60.00.
    expect(app(PriceDisplay::class)->varies($product->variants))->toBeTrue();

    // One agreed price for every variant is not a range.
    agreePrice($customer, $product, 4250);
    app()->forgetScopedInstances();

    expect(app(PriceDisplay::class)->varies($product->variants))->toBeFalse();
});

it('shows the agreed price, with no "From", on a product card', function (): void {
    [$user, $customer] = clientBuyer('cards@builder.example');
    $product = clientProduct('Card Agreed Boot');
    $product->variants->last()->prices()->update(['price' => 6000]);
    agreePrice($customer, $product, 4250);

    $this->actingAs($user, 'web');

    $card = Blade::render('<x-storefront.product-card :product="$product" />', ['product' => $product->load('variants.prices', 'variants.values.option', 'brand', 'defaultUrl', 'thumbnail')]);

    expect($card)->toContain('£42.50')->not->toContain('From');
});
