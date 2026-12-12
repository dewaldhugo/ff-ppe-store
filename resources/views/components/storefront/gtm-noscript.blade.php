{{-- Google Tag Manager's noscript fallback, immediately after <body> (Google's own install
     instructions). TEMPORARILY always rendered, to match gtm-head.blade.php while verifying the
     install in Google Tag Manager's own checker. Restore the consent gate below once verified. --}}
{{-- @if (\App\Support\CookieConsent::analyticsGranted()) --}}
<noscript><iframe src="https://www.googletagmanager.com/ns.html?id=GTM-W5DVT6TM" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>
{{-- @endif --}}
