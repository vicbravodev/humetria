{{-- A poster to hang (board V4-Carteles): one letter sheet with the company's brand, what it is for, the QR with the address to
     type if it fails, and what it promises (or the steps to follow). A poster, not a record: no folio, no signatures, no running head; large type, to be read
     from a distance. A page of its own, apart from the screen. No style="" (CSP). --}}
@props(['brand', 'caption', 'title', 'lead', 'qr', 'qrAlt', 'url', 'items', 'center' => null, 'credit' => true])
@php($parts = explode('/', (string) preg_replace('#^https?://#', '', $url)))
<!DOCTYPE html>
<html lang="es-MX">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ $caption }} · {{ $brand->name }}</title>
        @fonts
        <style nonce="{{ Vite::cspNonce() }}">
            :root { color-scheme: light; --primary: #0b7a6f; }
            * { box-sizing: border-box; }
            @page { size: letter portrait; margin: 0; }
            html, body { margin: 0; background: #e9eeec; }
            body { font: 16pt/1.4 Figtree, system-ui, sans-serif; color: #14211f; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
            .actions { max-width: 8.5in; margin: 24px auto 16px; padding: 0 16px; }
            button { font: inherit; font-size: 14px; padding: 10px 18px; cursor: pointer; }
            .sheet { width: 8.5in; height: 11in; margin: 0 auto 24px; background: #fff; padding: 0.75in 0.8in 0.6in; display: flex; flex-direction: column; justify-content: space-between; gap: 0.3in; overflow: hidden; }
            header { display: flex; justify-content: space-between; align-items: center; gap: 16pt; border-bottom: 3pt solid var(--primary); padding-bottom: 12pt; }
            .company { display: flex; align-items: center; gap: 10pt; font-weight: 700; font-size: 17pt; min-width: 0; }
            .logo { display: block; height: 40pt; width: auto; max-width: 220pt; object-fit: contain; object-position: left; }
            .initials { display: inline-flex; align-items: center; justify-content: center; width: 40pt; height: 40pt; border-radius: 8pt; background: var(--primary); color: #fff; font-size: 15pt; font-weight: 700; flex-shrink: 0; }
            .center { font-size: 14pt; color: #3f4d49; text-align: right; }
            .caption { font-size: 13pt; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; color: var(--primary); margin: 0 0 8pt; }
            h1 { font-size: 40pt; line-height: 1.08; letter-spacing: -0.01em; margin: 0 0 14pt; text-wrap: balance; }
            .lead { font-size: 19pt; color: #3f4d49; margin: 0; }
            .qr { display: flex; align-items: center; gap: 22pt; }
            .qr > div { flex: 1; min-width: 0; }
            .qr img { width: 2.6in; height: 2.6in; border: 3pt solid #14211f; border-radius: 12pt; padding: 8pt; flex-shrink: 0; }
            .qr p { margin: 0 0 6pt; }
            .scan { font-size: 20pt; font-weight: 700; }
            .address { font: 11.5pt/1.35 ui-monospace, SFMono-Regular, Menlo, monospace; overflow-wrap: normal; }
            .address span { white-space: nowrap; }
            ul { list-style: none; margin: 0; padding: 0; display: grid; gap: 12pt; }
            li { display: flex; align-items: center; gap: 12pt; font-size: 19pt; }
            li svg { width: 24pt; height: 24pt; flex-shrink: 0; color: var(--primary); }
            footer { text-align: center; font-size: 10pt; color: #56635f; }
            @media print {
                html, body { background: #fff; }
                .actions { display: none; }
                .sheet { margin: 0; }
            }
        </style>
        @if ($brand->css !== null)
            <style nonce="{{ Vite::cspNonce() }}">{!! $brand->css !!}</style>
        @endif
    </head>
    <body>
        <div class="actions"><button type="button" id="print">Imprimir o guardar como PDF</button></div>
        <main class="sheet">
            <header>
                <div class="company">
                    @if ($brand->logo !== null)
                        <img class="logo" src="{{ $brand->logo->url }}" alt="{{ $brand->name }}" width="{{ $brand->logo->width }}" height="{{ $brand->logo->height }}">
                    @else
                        <span class="initials">{{ $brand->initials }}</span><span>{{ $brand->name }}</span>
                    @endif
                </div>
                @if ($center !== null)
                    <div class="center">{{ $center }}</div>
                @endif
            </header>
            <div>
                <p class="caption">{{ $caption }}</p>
                <h1>{{ $title }}</h1>
                <p class="lead">{{ $lead }}</p>
            </div>
            <div class="qr">
                <img src="{{ $qr }}" alt="{{ $qrAlt }}">
                <div>
                    <p class="scan">Escanee con su celular</p>
                    {{-- The address breaks only after a slash, never inside a part, so it is typed as it is printed. --}}
                    <p class="address">@foreach ($parts as $index => $part)<span>{{ $part }}{{ $loop->last ? '' : '/' }}</span>{!! $loop->last ? '' : '<wbr>' !!}@endforeach</p>
                </div>
            </div>
            <ul>
                @foreach ($items as $item)
                    <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/></svg>{{ $item }}</li>
                @endforeach
            </ul>
            {{-- A poster for the people of one company (a signup link) names no platform: credit false. --}}
            @if ($credit)
                <footer>Hecho con Humetría</footer>
            @endif
        </main>
        <script nonce="{{ Vite::cspNonce() }}">document.getElementById('print').addEventListener('click', () => window.print());</script>
    </body>
</html>
