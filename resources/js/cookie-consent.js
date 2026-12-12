// The cookie consent banner (resources/views/components/storefront/cookie-banner.blade.php) and the
// "Manage cookie preferences" control on the Cookie Policy page. The choice is stored as a first-party
// `cookie_consent` cookie (JSON, e.g. {"analytics":true}), read server-side by App\Support\CookieConsent
// to decide whether to print the Google Tag Manager tags (resources/views/components/storefront/gtm-*.blade.php).
// Accepting here also loads GTM immediately, matching the gtm-head markup exactly, so this session is
// tracked without waiting for the next page load.
const COOKIE_NAME = "cookie_consent";
const COOKIE_DAYS = 180;
const GTM_ID = "GTM-W5DVT6TM";

function setConsentCookie(analytics) {
    const expires = new Date(Date.now() + COOKIE_DAYS * 24 * 60 * 60 * 1000).toUTCString();
    const secure = window.location.protocol === "https:" ? "; Secure" : "";
    document.cookie = `${COOKIE_NAME}=${encodeURIComponent(JSON.stringify({ analytics }))}; expires=${expires}; path=/; SameSite=Lax${secure}`;
}

function clearConsentCookie() {
    document.cookie = `${COOKIE_NAME}=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/`;
}

function loadGoogleTagManager() {
    window.dataLayer = window.dataLayer || [];
    window.gtag = window.gtag || function () { window.dataLayer.push(arguments); };
    window.gtag("js", new Date());

    const script = document.createElement("script");
    script.async = true;
    script.src = `https://www.googletagmanager.com/gtm.js?id=${GTM_ID}`;
    document.head.appendChild(script);
}

export function initCookieConsent() {
    const banner = document.querySelector("[data-cookie-banner]");

    banner?.querySelector("[data-cookie-accept]")?.addEventListener("click", () => {
        setConsentCookie(true);
        loadGoogleTagManager();
        banner.remove();
    });

    banner?.querySelector("[data-cookie-reject]")?.addEventListener("click", () => {
        setConsentCookie(false);
        banner.remove();
    });

    document.querySelector("[data-cookie-manage]")?.addEventListener("click", () => {
        clearConsentCookie();
        window.location.reload();
    });
}
