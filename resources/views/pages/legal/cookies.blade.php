{{--
    Cookie Policy. Route: /cookies (route name cookies), see routes/web.php.

    Describes the cookies the site sets today: the Laravel session, its security token and the optional
    "keep me logged in" cookie, plus Stripe on the checkout (all strictly necessary, no consent needed),
    and Google Tag Manager, which is analytics and only loads once a visitor accepts it in the cookie
    banner (x-storefront.cookie-banner, App\Support\CookieConsent, resources/js/cookie-consent.js). It
    has not had legal review.
--}}
@php
    $email = \App\Support\Store::email();
@endphp

<x-storefront.legal-page
    title="Cookie Policy"
    description="The cookies Frontline Safety Gear uses, what each one does and how to control them."
    updated="21 November 2026"
    :canonical="route('cookies')"
>
    <h2>1. What cookies are</h2>
    <p>Cookies are small text files that a website puts on your device. Some are needed for a website to work. Others are used to measure visits or to show advertising.</p>

    <h2>2. Strictly necessary cookies</h2>
    <p>These make the website work and cannot be switched off. UK law allows us to use cookies like these without asking for your consent.</p>
    <div class="legal-table-wrap">
        <table>
            <thead>
                <tr><th>Cookie</th><th>What it does</th><th>How long it lasts</th></tr>
            </thead>
            <tbody>
                <tr>
                    <td>Session cookie</td>
                    <td>Keeps you signed in as you move between pages, and remembers your cart and your progress through the checkout.</td>
                    <td>Until you have been inactive for two hours, or you sign out.</td>
                </tr>
                <tr>
                    <td>XSRF-TOKEN</td>
                    <td>A security token that checks a form or request really comes from our website, to protect your account against forged requests.</td>
                    <td>Until you have been inactive for two hours.</td>
                </tr>
                <tr>
                    <td>Remember me</td>
                    <td>Only set if you tick &ldquo;keep me logged in&rdquo; when you sign in. It keeps you signed in on that device.</td>
                    <td>Until you sign out, or it expires.</td>
                </tr>
                <tr>
                    <td>cookie_consent</td>
                    <td>Remembers the choice you make in the cookie banner below, so we do not ask you again on every visit.</td>
                    <td>180 days.</td>
                </tr>
            </tbody>
        </table>
    </div>

    <h2>3. Analytics cookies (optional)</h2>
    <p>With your consent, we use Google Tag Manager to load analytics tools that help us understand how the site is used, such as which pages are visited, so we can improve it. These are only loaded if you choose &ldquo;Accept all&rdquo; in the cookie banner; choosing &ldquo;Reject non-essential&rdquo; keeps them off.</p>

    <h2>4. Card payments</h2>
    <p>When you pay by card, the checkout loads a payment form from Stripe, our payment provider. Stripe may set its own cookies or use similar technology to take your payment securely and to prevent fraud. We do not control these. Stripe explains how it uses them in its own privacy information.</p>

    <h2>5. Your consent</h2>
    <p>The first time you visit, a banner asks you to accept or reject analytics cookies; the two choices are given equal weight, and nothing but strictly necessary cookies is set until you choose. Your choice is kept for 180 days. You can change your mind at any time:</p>
    <p><button type="button" class="font-semibold text-brand-blue underline" data-cookie-manage>Manage cookie preferences</button></p>

    <h2>6. Controlling cookies</h2>
    <p>You can also delete or block cookies in your browser settings. Your browser&rsquo;s help pages explain how. If you block the strictly necessary cookies above, you will not be able to sign in, use your cart or place an order.</p>

    <h2>7. More information</h2>
    <p>Our <a href="{{ route('privacy') }}">Privacy Policy</a> explains how we use your personal information. If you have a question about cookies, email <a href="mailto:{{ $email }}">{{ $email }}</a>.</p>
</x-storefront.legal-page>
