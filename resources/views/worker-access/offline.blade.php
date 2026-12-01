<!DOCTYPE html>
{{--
    The shell of the installed app (WorkerAccess\InstallableAppController::offline): the service worker keeps this page and
    the phone opens it with no network. Static on purpose: no script without a src (the bundle `offline` does what an inline
    one would, dark mode included), no person, no session, no CSRF token and no clock. Not an Inertia page.
--}}
<html lang="es-MX">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta property="csp-nonce" nonce="{{ Vite::cspNonce() }}">
        <meta name="app-revision" content="{{ config('app.revision') }}">
        @if ($swKill)
            <meta name="pwa-sw-kill" content="1">
        @endif

        <title>{{ $company }}</title>
        {{-- The name iOS proposes for the icon: the manifest's short name. --}}
        <meta name="apple-mobile-web-app-title" content="{{ $shortName }}">

        <style nonce="{{ Vite::cspNonce() }}">
            html {
                background-color: #FBFDFC;
            }

            html.dark {
                background-color: #0F1716;
            }
        </style>

        @include('partials.icons', ['appIcon' => $appIcon])
        {{-- The icon a push notice wears (sw-rules, noticeIcon): the worker reads it from this shell, kept at install, never from the network. --}}
        <meta name="notice-icon" content="{{ $appIcon?->any192 ?? '/app-icon-192.png' }}">
        <link rel="manifest" href="{{ route('worker.app.manifest', request()->route('tenant')) }}">
        {{-- The status bar keeps the page's own background with no network too (the same as app.blade.php). --}}
        <meta name="theme-color" content="#fbfdfc" media="(prefers-color-scheme: light)">
        <meta name="theme-color" content="#0f1716" media="(prefers-color-scheme: dark)">

        @fonts

        @vite(['resources/css/app.css', 'resources/js/offline.tsx'])
        @if (is_string($brandCss))
            {{-- The accent of the company (BrandPalette, always readable), after the stylesheet so it wins. Only hex colors we wrote. --}}
            <style id="brand-accent" nonce="{{ Vite::cspNonce() }}">{!! $brandCss !!}</style>
        @endif
    </head>
    <body class="font-sans antialiased">
        <div id="offline-app" data-company="{{ $company }}" data-home-url="{{ $homeUrl }}" data-punch-url="{{ $punchUrl }}" data-deliver-url="{{ $deliverUrl }}" data-tickets-url="{{ $ticketsUrl }}"></div>
    </body>
</html>
