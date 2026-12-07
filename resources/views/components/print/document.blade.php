{{-- The sheet of every printed document: letterhead with the company's brand, folio, running head, page numbers and the
     Humetría seal. A page of its own, apart from the screen, so it always carries everything. No style="" (CSP). --}}
@props(['sheet', 'title', 'subtitle' => null, 'signed' => false, 'landscape' => false])
<!DOCTYPE html>
<html lang="es-MX">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ $title }} · {{ $sheet['company'] }}</title>
        @fonts
        <style nonce="{{ Vite::cspNonce() }}">
            :root { color-scheme: light; --primary: #0b7a6f; }
            * { box-sizing: border-box; }
            @page {
                size: letter {{ $landscape ? 'landscape' : 'portrait' }};
                margin: 16mm 14mm;
                @top-left { content: "{!! $sheet['running'] !!}"; font: 7pt system-ui, sans-serif; color: #56635f; }
                @bottom-left { content: 'Hecho con Humetría'; font: 7pt system-ui, sans-serif; color: #56635f; }
                @bottom-right { content: 'Página ' counter(page) ' de ' counter(pages); font: 7pt system-ui, sans-serif; color: #56635f; }
            }
            @page :first { @top-left { content: none; } }
            body { font: 9.5pt/1.45 Figtree, system-ui, sans-serif; color: #14211f; background: #fff; margin: 0; padding: 24px; font-variant-numeric: tabular-nums; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
            main { max-width: {{ $landscape ? '1040px' : '800px' }}; margin: 0 auto; }
            .actions { margin-bottom: 20px; }
            button { font: inherit; font-size: 14px; padding: 10px 18px; cursor: pointer; }
            header { display: flex; justify-content: space-between; align-items: flex-end; gap: 20px; border-bottom: 2pt solid var(--primary); padding-bottom: 8pt; }
            .logo { display: block; height: 21pt; width: auto; max-width: 150pt; object-fit: contain; object-position: left; margin-bottom: 3pt; }
            h1 { font-size: 17pt; line-height: 1.15; margin: 1pt 0; }
            h2 { font-size: 11pt; margin: 16pt 0 6pt; break-after: avoid; }
            p { margin: 0 0 4pt; }
            .muted { color: #56635f; }
            .meta { display: grid; grid-template-columns: auto auto; gap: 1pt 10pt; text-align: right; font-size: 8pt; margin: 0; white-space: nowrap; }
            .meta dt { color: #56635f; }
            .meta dd { margin: 0; font-weight: 600; }
            .banner { border: 0.75pt solid #14211f; border-radius: 4pt; padding: 6pt 9pt; margin-top: 10pt; font-size: 8.5pt; }
            .facts { display: grid; grid-template-columns: 130pt 1fr; gap: 3pt 12pt; margin: 8pt 0 0; }
            .facts dt { color: #56635f; }
            .facts dd { margin: 0; white-space: pre-line; overflow-wrap: anywhere; }
            .quote { border-left: 2pt solid var(--primary); padding-left: 9pt; white-space: pre-line; overflow-wrap: anywhere; }
            table { width: 100%; border-collapse: collapse; }
            table + table { margin-top: 10pt; }
            thead { display: table-header-group; }
            tr { break-inside: avoid; }
            th { text-align: left; font-size: 7.5pt; font-weight: 600; color: #56635f; border-bottom: 1pt solid #14211f; padding: 3pt 4pt; }
            td { border-bottom: 0.5pt solid #dce5e2; padding: 3.5pt 4pt; vertical-align: top; overflow-wrap: break-word; }
            td.text { white-space: pre-line; overflow-wrap: anywhere; }
            .nowrap { white-space: nowrap; width: 1%; }
            .note { margin-top: 14pt; font-size: 8pt; color: #56635f; }
            .certificate { margin-top: 20pt; gap: 8pt 12pt; font-size: 10.5pt; }
            .pre { white-space: pre-line; overflow-wrap: anywhere; }
            .contract { font-size: 10.5pt; line-height: 1.55; margin-top: 14pt; }
            .contract ol { list-style: none; padding: 0; margin: 10pt 0; display: grid; gap: 7pt; }
            .contract li { display: grid; grid-template-columns: 30pt 1fr; gap: 4pt; }
            .contract .number { font-weight: 600; }
            .statement { margin: 22pt 0 0; font-size: 12pt; line-height: 1.6; }
            .close { break-inside: avoid; }
            .sign { display: grid; grid-template-columns: 1fr 1fr; gap: 40pt; margin-top: 44pt; text-align: center; font-size: 8pt; break-inside: avoid; }
            .sign div { border-top: 0.75pt solid #14211f; padding-top: 4pt; }
            /* A phone opens the sheet too (the person's acta): the folio and the date go under the title instead of past the
               screen's edge. Only on screen: the sheet prints as it always did. */
            @media screen and (max-width: 640px) {
                body { padding: 16px; }
                header { flex-wrap: wrap; align-items: flex-start; }
                .meta { text-align: left; }
            }
            @media print {
                body { padding: 0; }
                main { max-width: none; }
                .actions { display: none; }
            }
        </style>
        {{-- What only one kind of document draws (its cards, its charts), after the common sheet and before the brand. --}}
        @isset($styles)
            <style nonce="{{ Vite::cspNonce() }}">{{ $styles }}</style>
        @endisset
        @if ($sheet['brand']?->css !== null)
            <style nonce="{{ Vite::cspNonce() }}">{!! $sheet['brand']->css !!}</style>
        @endif
    </head>
    <body>
        <main>
            <div class="actions"><button type="button" id="print">Imprimir o guardar como PDF</button></div>
            <header>
                <div>
                    @if ($sheet['brand']?->logo !== null)
                        <img class="logo" src="{{ $sheet['brand']->logo->url }}" alt="{{ $sheet['brand']->name }}" width="{{ $sheet['brand']->logo->width }}" height="{{ $sheet['brand']->logo->height }}">
                    @endif
                    <div class="muted">{{ $sheet['company'] }} · {{ $sheet['subject'] }}</div>
                    <h1>{{ $title }}</h1>
                    @if ($subtitle !== null)
                        <div class="muted">{{ $subtitle }}</div>
                    @endif
                </div>
                <dl class="meta">
                    <dt>Folio</dt><dd>{{ $sheet['folio'] }}</dd>
                    <dt>Generado</dt><dd>{{ $sheet['generatedAt'] }}</dd>
                    @if ($sheet['generatedBy'] !== null) <dt>Por</dt><dd>{{ $sheet['generatedBy'] }}</dd> @endif
                </dl>
            </header>
            {{ $slot }}
            {{-- The signatures never end up alone on a sheet: they stay with the end of the document (the `close` slot). --}}
            <div class="close">
                {{ $close ?? '' }}
                @if ($signed)
                    <div class="sign"><div>Representante de la empresa · nombre y firma</div><div>Recibió · nombre, cargo, fecha y firma</div></div>
                @endif
            </div>
        </main>
        <script nonce="{{ Vite::cspNonce() }}">document.getElementById('print').addEventListener('click', () => window.print());</script>
    </body>
</html>
