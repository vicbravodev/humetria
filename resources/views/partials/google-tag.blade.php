{{-- The Google tag (App\Http\GoogleTag): the container, and gtag() for the Google Ads conversion that resources/js/lib/analytics.ts reports once per demo request. Outside the Inertia head, like the analytics block: it lives for the whole document. --}}
<script async nonce="{{ Vite::cspNonce() }}" src="https://www.googletagmanager.com/gtm.js?id={{ $googleTagId }}"></script>
<script nonce="{{ Vite::cspNonce() }}">
    window.dataLayer = window.dataLayer || [];
    function gtag(){dataLayer.push(arguments);}
    gtag('js', new Date());
</script>
