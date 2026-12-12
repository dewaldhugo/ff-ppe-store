{{-- Google Tag Manager's noscript fallback, immediately after <body> (Google's own install
     instructions). Only once the visitor has accepted analytics cookies: without JavaScript they
     can never click Accept in the cookie banner, so this stays out until a prior visit consented. --}}
@if (\App\Support\CookieConsent::analyticsGranted())
<noscript><iframe src="https://www.googletagmanager.com/ns.html?id=GTM-W5DVT6TM" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>
@endif
