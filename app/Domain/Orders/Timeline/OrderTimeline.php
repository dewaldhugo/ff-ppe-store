<?php

declare(strict_types=1);

namespace App\Domain\Orders\Timeline;

use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Lunar\Models\Order;
use Spatie\Activitylog\Models\Activity;

/**
 * What a customer may see of an order's history, newest first and grouped by day, like the Timeline in
 * the admin (Lunar's activity feed).
 *
 * It builds on what Lunar already records and records nothing of its own:
 * - the order's own `placed_at`: "Order placed";
 * - the `status-update` entries Lunar's OrderObserver writes to the activity log whenever the status
 *   changes (staff in the admin, or the Stripe payment settling): only the statuses in STATUSES are shown;
 * - successful refund transactions (Lunar's Stripe payment type writes one): "Refund issued".
 *
 * Everything is on an allow list. Other activity on the order (field changes, staff comments, notification
 * emails, the staff name behind any entry, internal statuses such as "Payment Offline", amounts, card
 * details, supplier and cost data) is never read into an event, so it cannot leak by accident. A status
 * that is not listed here is simply left out. Lunar has no tracking number or carrier field, so none is shown.
 */
final class OrderTimeline
{
    /**
     * Status handle (config/lunar/orders.php) => [title, sentence] shown to the customer.
     *
     * @var array<string, array{0: string, 1: string, 2: string}>
     */
    public const array STATUSES = [
        'payment-received' => ['Payment received', 'We have received your payment.', TimelineEvent::PAYMENT],
        'dispatched' => ['Dispatched', 'Your order has left us and is on its way.', TimelineEvent::DISPATCHED],
        'cancelled' => ['Order cancelled', 'This order has been cancelled.', TimelineEvent::PROBLEM],
    ];

    /**
     * @return Collection<int, array{date: CarbonInterface, events: Collection<int, TimelineEvent>}>
     */
    public function days(Order $order): Collection
    {
        return $this->events($order)
            ->groupBy(fn (TimelineEvent $event): string => $event->at->format('Y-m-d'))
            ->map(fn (Collection $events): array => ['date' => $events->first()->at->copy()->startOfDay(), 'events' => $events])
            ->values();
    }

    /**
     * Newest first. Events with the same time keep their order of happening, so "Order placed" stays
     * before "Payment received" when both happen in the same second.
     *
     * @return Collection<int, TimelineEvent>
     */
    public function events(Order $order): Collection
    {
        /** @var Collection<int, array{0: TimelineEvent, 1: int}> $found */
        $found = collect();

        if ($order->placed_at !== null) {
            $found->push([new TimelineEvent('Order placed', 'We have received your order.', $order->placed_at, TimelineEvent::PLACED), 0]);
        }

        $order->activities()
            ->where('event', 'status-update')
            ->orderBy('id')
            ->get(['id', 'created_at', 'properties'])
            ->each(function (Activity $log) use ($found): void {
                $status = (string) $log->getExtraProperty('new');

                if (! isset(self::STATUSES[$status])) {
                    return;
                }

                [$title, $detail, $kind] = self::STATUSES[$status];
                $found->push([new TimelineEvent($title, $detail, $log->created_at, $kind), (int) $log->id]);
            });

        $order->transactions()
            ->where('type', 'refund')
            ->where('success', true)
            ->get(['id', 'created_at'])
            ->each(fn ($transaction) => $found->push([
                new TimelineEvent('Refund issued', 'A refund has been issued for this order.', $transaction->created_at, TimelineEvent::PROBLEM),
                // After the status changes of the same second.
                PHP_INT_MAX,
            ]));

        return $found
            ->sort(fn (array $a, array $b): int => [$a[0]->at->getTimestamp(), $a[1]] <=> [$b[0]->at->getTimestamp(), $b[1]])
            ->reverse()
            ->map(fn (array $pair): TimelineEvent => $pair[0])
            ->values();
    }
}
