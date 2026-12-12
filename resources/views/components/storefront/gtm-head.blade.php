{{-- Google Tag Manager, immediately after <head> (Google's own install instructions). Only once the
     visitor has accepted analytics cookies in the cookie banner (App\Support\CookieConsent). --}}
@if (\App\Support\CookieConsent::analyticsGranted())
<script async src="https://www.googletagmanager.com/gtm.js?id=GTM-W5DVT6TM"></script>
<script>
    window.dataLayer = window.dataLayer || [];
    function gtag(){dataLayer.push(arguments);}
    gtag('js', new Date());
</script>
@endif
