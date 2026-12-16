@props(['days'])

{{--
    The customer's order timeline (App\Domain\Orders\Timeline\OrderTimeline): newest first, a dot per event on a
    vertical line, the time on the right, grouped under a date heading, like the admin's Timeline but light and
    with customer-safe words only. $days is the grouped list the class returns.
--}}
@php
    $dot = [
        'placed' => 'bg-brand-blue',
        'payment' => 'bg-success',
        'dispatched' => 'bg-brand-teal',
        'problem' => 'bg-danger',
    ];
@endphp

<section class="mt-8 border-t border-border pt-6" aria-labelledby="order-timeline-heading" data-order-timeline>
    <h2 id="order-timeline-heading" class="text-lg font-bold">Order timeline</h2>

    @if ($days->isEmpty())
        <p class="mt-3 text-sm text-ink-muted" data-timeline-empty>Nothing has happened on this order yet.</p>
    @else
        <div class="relative mt-4">
            <span class="absolute inset-y-1 left-[7px] w-0.5 rounded-full bg-border" aria-hidden="true"></span>

            <div class="space-y-6">
                @foreach ($days as $day)
                    <div data-timeline-day>
                        <h3 class="pl-8 text-sm font-bold">{{ $day['date']->format('F jS, Y') }}</h3>

                        <ol class="mt-3 space-y-5">
                            @foreach ($day['events'] as $event)
                                <li class="relative pl-8" data-timeline-event>
                                    <span class="{{ $dot[$event->kind] ?? 'bg-ink-muted' }} absolute left-0 top-0.5 size-4 rounded-full ring-4 ring-white" aria-hidden="true"></span>
                                    <div class="flex items-start justify-between gap-4">
                                        <div>
                                            <p class="text-sm font-semibold">{{ $event->title }}</p>
                                            @if ($event->detail)
                                                <p class="text-sm text-ink-muted">{{ $event->detail }}</p>
                                            @endif
                                        </div>
                                        <time class="shrink-0 text-xs text-ink-muted" datetime="{{ $event->at->toIso8601String() }}">{{ $event->at->format('H:i') }}</time>
                                    </div>
                                </li>
                            @endforeach
                        </ol>
                    </div>
                @endforeach
            </div>
        </div>
    @endif
</section>
