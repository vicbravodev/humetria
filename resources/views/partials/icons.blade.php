{{--
    The icons of the page: the company's app icon when its page has one (Configuración › Marca, CompanyAppIcon), Humetría's
    otherwise. resources/js/lib/brand-icons.ts swaps the same set on an Inertia visit.
--}}
@if (is_string($favicon = data_get($appIcon ?? null, 'favicon32')))
    <link rel="icon" href="{{ $favicon }}" sizes="32x32" type="image/png">
    <link rel="icon" href="{{ data_get($appIcon, 'favicon48') }}" sizes="48x48" type="image/png">
    <link rel="apple-touch-icon" href="{{ data_get($appIcon, 'apple180') }}">
@else
    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="icon" href="/favicon-32.png" sizes="32x32" type="image/png">
    <link rel="apple-touch-icon" href="/apple-touch-icon-180.png">
@endif
