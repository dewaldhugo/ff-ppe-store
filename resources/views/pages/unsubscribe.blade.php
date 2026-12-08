{{--
    The page an email's unsubscribe link opens: /unsubscribe?email=name@example.com (route name unsubscribe). It shows the address and a
    confirmation. The address comes from the query string and is escaped by Blade ({{ }}), never echoed raw. Not indexed.
--}}
@php
    $email = request()->query('email');
    $email = is_string($email) ? $email : '';
@endphp

<x-layouts.storefront title="Unsubscribe" :noindex="true">
    <x-ui.container class="py-16">
        <div class="text-center" data-unsubscribe>
            @if ($email !== '')
                <p data-unsubscribe-email>Email: {{ $email }}</p>
            @endif
            <p class="mt-6">You have been successfully unsubscribed.</p>
        </div>
    </x-ui.container>
</x-layouts.storefront>
