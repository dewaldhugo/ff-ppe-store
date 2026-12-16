<?php

declare(strict_types=1);

namespace App\Domain\Orders\Timeline;

use Carbon\CarbonInterface;

/**
 * One line of the customer's order timeline. Only customer-safe words live here: a title, an optional
 * sentence and a time. No staff name, note, supplier or cost ever reaches this class.
 */
final readonly class TimelineEvent
{
    public const string PLACED = 'placed';

    public const string PAYMENT = 'payment';

    public const string DISPATCHED = 'dispatched';

    public const string PROBLEM = 'problem';

    /**
     * @param  self::PLACED|self::PAYMENT|self::DISPATCHED|self::PROBLEM  $kind  Picks the dot colour.
     */
    public function __construct(
        public string $title,
        public ?string $detail,
        public CarbonInterface $at,
        public string $kind,
    ) {}
}
