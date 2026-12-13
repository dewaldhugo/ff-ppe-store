@props(['rows', 'live' => true, 'rowErrors' => []])

{{--
    The quantity-per-size table. When $live is false this is a preloaded, inactive colour's
    table: it has no wire:model, so typing in it (while hidden) does nothing lasting, and its
    rows carry a different set of data attributes (data-preload-*, not data-size-*) so nothing
    elsewhere on the page can ever mistake it for the one real, active table. It exists only so
    switching to that colour shows its rows at once, with no wait for the round trip that makes
    it the live one.
--}}
<table class="w-full text-left text-sm" @if ($live) data-size-table @else data-preload-table @endif>
    <thead>
        <tr class="border-b border-border text-ink-muted">
            <th scope="col" class="pb-2 pr-4 font-semibold">UK Size</th>
            <th scope="col" class="pb-2 pr-4 font-semibold">EU Size</th>
            <th scope="col" class="pb-2 pr-4 font-semibold">Quantity</th>
            <th scope="col" class="pb-2 font-semibold">Stock</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($rows as $row)
            <tr
                @if ($live) wire:key="size-row-{{ $row['key'] }}" @endif
                @if ($live) data-size-row="{{ $row['key'] }}" @else data-preload-size-row="{{ $row['key'] }}" @endif
                @class(['border-b border-border last:border-0', 'bg-surface-muted' => $row['stock'] <= 0])
            >
                <td class="py-2 pr-4 align-top">{{ $row['name'] }}</td>
                <td class="py-2 pr-4 align-top text-ink-muted">{{ $row['euSize'] ?? '—' }}</td>
                <td class="py-2 pr-4 align-top">
                    <input
                        type="text"
                        inputmode="numeric"
                        pattern="[0-9]*"
                        autocomplete="off"
                        x-on:input="$el.value = $el.value.replace(/[^0-9]/g, '')"
                        @if ($row['stock'] > 0) data-max="{{ $row['stock'] }}" @endif
                        @disabled($row['stock'] <= 0)
                        @if ($live)
                            {{-- Deferred, not live: several rows can be typed before the one submit, with no risk of one row's update racing another's. Livewire fills the value from sizeQuantities itself, prefilled from the cart. fieldKey, not key: a half size's key has a dot in it, which wire:model would read as a nested path. --}}
                            wire:model="sizeQuantities.{{ $row['fieldKey'] }}"
                            @if (isset($rowErrors[$row['key']])) aria-invalid="true" aria-describedby="error-size-{{ $row['key'] }}" @endif
                            data-size-quantity="{{ $row['key'] }}"
                        @else
                            {{-- Not wired up to Livewire, so its starting value is set here directly, from the same cart figures the live table's own fields are prefilled from. --}}
                            @if ($row['inCart'] > 0) value="{{ $row['inCart'] }}" @endif
                            data-preload-size-quantity="{{ $row['key'] }}"
                        @endif
                        @class([
                            'w-12 rounded border px-[4px] py-[2px] text-sm',
                            'border-border-strong' => ! isset($rowErrors[$row['key']]),
                            'border-danger' => isset($rowErrors[$row['key']]),
                            'cursor-not-allowed bg-surface-muted text-ink-muted' => $row['stock'] <= 0,
                        ])
                    >

                    @if ($live && isset($rowErrors[$row['key']]))
                        <p id="error-size-{{ $row['key'] }}" role="alert" class="mt-1 text-xs font-semibold text-danger">{{ $rowErrors[$row['key']] }}</p>
                    @endif
                </td>
                <td @class(['py-2 align-top font-semibold', 'text-danger' => $row['stock'] <= 5, 'text-brand-navy' => $row['stock'] > 5])>
                    {{ $row['stock'] > 0 ? $row['stock'].' available' : 'Out of stock' }}
                </td>
            </tr>
        @endforeach
    </tbody>
</table>
