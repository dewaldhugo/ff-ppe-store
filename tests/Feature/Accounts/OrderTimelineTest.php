<?php

declare(strict_types=1);

use App\Domain\Orders\Timeline\OrderTimeline;
use App\Livewire\Checkout\CheckoutPage;
use App\Models\User;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Lunar\Admin\Models\Staff;
use Lunar\Facades\CartSession;
use Lunar\Models\Cart;
use Lunar\Models\Channel;
use Lunar\Models\Currency;
use Lunar\Models\Order;
use Tests\Support\CatalogueFactory;

// The order timeline on the customer's order page (App\Domain\Orders\Timeline\OrderTimeline): built from what
// Lunar already records, newest first, customer-safe words only.

/** Places a real order on 30 day terms through the checkout, as the member area tests do. */
function timelineOrder(User $user): Order
{
    $variant = CatalogueFactory::product('Timeline Boot '.Str::random(4), [['stock' => 50]], 'published', 5000, 'standard')->variants->sole();

    $cart = Cart::query()->create([
        'currency_id' => Currency::getDefault()->id,
        'channel_id' => Channel::getDefault()->id,
        'user_id' => $user->id,
    ]);
    $cart->lines()->create(['purchasable_type' => $variant->getMorphClass(), 'purchasable_id' => $variant->id, 'quantity' => 1, 'meta' => []]);
    CartSession::use($cart);

    Livewire::actingAs($user, 'web')->test(CheckoutPage::class)
        ->set('full_name', 'Jo Builder')
        ->set('email', 'jo@builder.example')
        ->set('phone', '020 8289 5858')
        ->set('company_name', 'Builder Ltd')
        ->set('ship_line_one', '1 High Street')
        ->set('ship_city', 'Bromley')
        ->set('ship_postcode', 'BR5 3QX')
        ->call('placeOrder')
        ->assertHasNoErrors();

    return Order::query()->where('user_id', $user->id)->latest('id')->firstOrFail();
}

/** Writes the activity entry Lunar's OrderObserver writes for a status change, caused by someone. */
function logStatus(Order $order, string $new, ?Staff $by = null): void
{
    $logger = activity()->performedOn($order)->event('status-update')->withProperties(['new' => $new, 'previous' => $order->status]);

    if ($by !== null) {
        $logger->causedBy($by);
    }

    $logger->log('status-update');
}

beforeEach(function (): void {
    config()->set('store.noindex', true);
    $this->member = User::factory()->withAccountTerms()->create(['name' => 'Jo Builder', 'email' => 'jo@builder.example']);
    $this->actingAs($this->member, 'web');
});

it('shows a new order with a single "Order placed" entry', function (): void {
    $order = timelineOrder($this->member);

    $html = $this->get(route('account.orders.show', $order->reference))->assertOk()->getContent();

    expect($html)->toContain('data-order-timeline')
        ->toContain('Order timeline')
        ->toContain('Order placed')
        ->toContain($order->placed_at->format('F jS, Y'))
        ->and(substr_count($html, 'data-timeline-event'))->toBe(1)
        ->and($html)->not->toContain('Payment received')
        ->not->toContain('Dispatched');
});

it('lists the customer-facing status changes newest first, under a date heading', function (): void {
    $order = timelineOrder($this->member);

    // Status changes made through the model are logged by Lunar's own observer, as staff and Stripe do.
    $order->update(['status' => 'payment-received']);
    $order->update(['status' => 'dispatched']);

    $html = $this->get(route('account.orders.show', $order->reference))->assertOk()->getContent();

    expect(substr_count($html, 'data-timeline-event'))->toBe(3)
        ->and(substr_count($html, 'data-timeline-day'))->toBe(1)
        ->and(strpos($html, 'Dispatched'))->toBeLessThan(strpos($html, 'Payment received'))
        ->and(strpos($html, 'Payment received'))->toBeLessThan(strpos($html, 'Order placed'));
});

it('groups events by day and puts the newest day first', function (): void {
    $order = timelineOrder($this->member);
    $order->update(['placed_at' => now()->subDays(3)]);
    $order->update(['status' => 'dispatched']);

    $days = app(OrderTimeline::class)->days($order->refresh());

    expect($days)->toHaveCount(2)
        ->and($days[0]['events']->first()->title)->toBe('Dispatched')
        ->and($days[1]['events']->first()->title)->toBe('Order placed')
        ->and($days[0]['date']->greaterThan($days[1]['date']))->toBeTrue();
});

it('keeps Order placed before Payment received when they happen in the same second', function (): void {
    $order = timelineOrder($this->member);
    logStatus($order, 'payment-received');

    $titles = app(OrderTimeline::class)->events($order)->pluck('title')->all();

    expect($titles)->toBe(['Payment received', 'Order placed']);
});

it('never shows staff names, comments, internal updates, supplier or cost data', function (): void {
    $order = timelineOrder($this->member);
    $staff = Staff::factory()->create(['first_name' => 'Regina', 'last_name' => 'Jurkowska']);

    $order->lines->first()->update(['meta' => array_merge((array) $order->lines->first()->meta, ['cost_price' => 91234, 'vendor_code' => 'SJ-SECRET'])]);
    activity()->causedBy($staff)->performedOn($order)->useLog('lunarpanel')->event('comment')->withProperties(['content' => 'Customer is a slow payer, hold stock'])->log('comment');
    activity()->causedBy($staff)->performedOn($order)->event('email-notification')->withProperties(['email' => 'secret@internal.example', 'template' => 'orders/activity/x.html', 'mailer' => 'X'])->log('email-notification');
    activity()->causedBy($staff)->performedOn($order)->event('updated')->withProperties(['attributes' => ['notes' => 'INTERNAL EDIT'], 'old' => []])->log('updated');
    logStatus($order, 'dispatched', $staff);
    // Statuses that are internal or transitional are left out.
    foreach (['payment-offline', 'processing', 'requires-capture', 'auth-pending', 'awaiting-payment', 'failed', 'some-new-status'] as $status) {
        logStatus($order, $status, $staff);
    }

    $html = $this->get(route('account.orders.show', $order->reference))->assertOk()->getContent();

    expect(substr_count($html, 'data-timeline-event'))->toBe(2)
        ->and($html)->toContain('Dispatched')
        ->not->toContain('Regina')
        ->not->toContain('Jurkowska')
        ->not->toContain('slow payer')
        ->not->toContain('secret@internal.example')
        ->not->toContain('INTERNAL EDIT')
        ->not->toContain('Order updated')
        ->not->toContain('SJ-SECRET')
        ->not->toContain('91234')
        ->not->toContain('Payment Offline')
        ->not->toContain('Authorisation Pending');
});

it('shows a cancelled order and a successful refund, without amounts or card details', function (): void {
    $order = timelineOrder($this->member);
    logStatus($order, 'cancelled');

    $order->transactions()->create([
        'success' => true, 'type' => 'refund', 'driver' => 'stripe', 'amount' => 9600, 'reference' => 're_SECRETREF',
        'status' => 'succeeded', 'card_type' => 'visa', 'last_four' => '4242', 'notes' => 'Staff note: goodwill',
    ]);
    $order->transactions()->create([
        'success' => false, 'type' => 'refund', 'driver' => 'stripe', 'amount' => 100, 'reference' => 're_FAILED',
        'status' => 'failed', 'card_type' => 'visa', 'last_four' => '4242', 'notes' => '',
    ]);
    // A capture is not a timeline entry of its own: the status change says the payment arrived.
    $order->transactions()->create([
        'success' => true, 'type' => 'capture', 'driver' => 'stripe', 'amount' => 9600, 'reference' => 'pi_SECRETREF',
        'status' => 'succeeded', 'card_type' => 'visa', 'last_four' => '4242', 'notes' => '',
    ]);

    $html = $this->get(route('account.orders.show', $order->reference))->assertOk()->getContent();

    expect(substr_count($html, 'data-timeline-event'))->toBe(3)
        ->and($html)->toContain('Order cancelled')
        ->toContain('Refund issued')
        ->not->toContain('re_SECRETREF')
        ->not->toContain('pi_SECRETREF')
        ->not->toContain('4242')
        ->not->toContain('goodwill');
});

it('does not show another customer\'s timeline', function (): void {
    $other = User::factory()->withAccountTerms()->create();
    $theirs = timelineOrder($other);
    logStatus($theirs, 'dispatched');

    $this->actingAs($this->member, 'web');

    $this->get(route('account.orders.show', $theirs->reference))->assertNotFound();
});

it('keeps the timeline to the order\'s own entries', function (): void {
    $mine = timelineOrder($this->member);
    $other = timelineOrder(User::factory()->withAccountTerms()->create());
    logStatus($other, 'dispatched');
    $this->actingAs($this->member, 'web');

    $html = $this->get(route('account.orders.show', $mine->reference))->assertOk()->getContent();

    expect(substr_count($html, 'data-timeline-event'))->toBe(1)->and($html)->not->toContain('Dispatched');
});

it('shows a tracking-free order page: no carrier or tracking number is invented', function (): void {
    $order = timelineOrder($this->member);
    logStatus($order, 'dispatched');

    $html = $this->get(route('account.orders.show', $order->reference))->assertOk()->getContent();

    expect(strtolower($html))->not->toContain('tracking number')->not->toContain('carrier');
});

it('says so when an order has nothing to show', function (): void {
    $order = timelineOrder($this->member);
    $order->update(['placed_at' => null]);

    expect(app(OrderTimeline::class)->events($order->refresh()))->toBeEmpty();
});
