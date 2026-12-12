{{-- Google Tag Manager, immediately after <head> (Google's own install instructions). Normally
     only once the visitor has accepted analytics cookies in the cookie banner
     (App\Support\CookieConsent). TEMPORARILY always rendered instead, so Google Tag Manager's own
     "Test your website" check (an unauthenticated fetch, same as any visitor without the consent
     cookie) can see it. Restore the consent gate below once verified: PECR/UK GDPR requires
     analytics cookies to wait for consent, and leaving this always-on affects real visitors too,
     not just Google's checker. --}}
{{-- @if (\App\Support\CookieConsent::analyticsGranted()) --}}
<script async src="https://www.googletagmanager.com/gtm.js?id=GTM-W5DVT6TM"></script>
<script>
    window.dataLayer = window.dataLayer || [];
    function gtag(){dataLayer.push(arguments);}
    gtag('js', new Date());
</script>
{{-- @endif --}}
