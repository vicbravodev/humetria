{{-- The acta of a signed document (spec §9): the document as it was signed, the stroke, who and when, how, the hash and the
     folio. The company's brand of today; the folio is the acta's own. --}}
<x-print.document :sheet="$sheet" title="Acta de firma">
    <x-slot:styles>
        .acta-proof { break-inside: avoid; }
        .acta-stroke { border: 0.75pt solid #dce5e2; border-radius: 6pt; padding: 8pt 12pt 10pt; margin-top: 14pt; }
        .acta-stroke svg { display: block; width: 240pt; height: 96pt; }
        .acta-stroke .signer { border-top: 0.75pt solid #14211f; padding-top: 4pt; margin-top: 4pt; }
        .acta-verify { display: flex; gap: 12pt; align-items: center; margin-top: 14pt; }
        .acta-verify img { width: 72pt; height: 72pt; flex-shrink: 0; }
        .hash { font-family: ui-monospace, monospace; font-size: 8pt; overflow-wrap: anywhere; }
    </x-slot:styles>

    <h2>{{ $acta['title'] }}</h2>
    @if ($acta['fileSha256'] !== null)
        <p class="muted">Archivo firmado por su huella; su contenido no cambia sin que la huella cambie.</p>
        <dl class="facts"><dt>Huella del archivo</dt><dd class="hash">{{ $acta['fileSha256'] }}</dd></dl>
    @endif
    @if ($acta['text'] === null)
        <p class="banner">El texto de este documento no está disponible. Su huella, abajo, sigue siendo la del texto que se firmó.</p>
    @else
        <p class="muted">Texto tal como se firmó</p>
        <div class="quote">{{ $acta['text'] }}</div>
    @endif

    {{-- The signature and its proof never part: the stroke, how, the hash, the folio and the QR go on one sheet. --}}
    <section class="acta-proof">
    <div class="acta-stroke">
        <p class="muted">Firma trazada</p>
        @if ($acta['lines'] === null)
            <p>Sin trazo: firmó solo con su llave.</p>
        @else
            <svg viewBox="0 0 1000 400" role="img" aria-label="Trazo de la firma">
                @foreach ($acta['lines'] as $points)
                    <polyline points="{{ $points }}" fill="none" stroke="#14211f" stroke-width="5" stroke-linecap="round" stroke-linejoin="round" />
                @endforeach
            </svg>
        @endif
        <div class="signer"><strong>{{ $acta['signerName'] }}</strong><br>{{ $acta['signedAt'] }} (hora de México)</div>
    </div>

    <dl class="facts">
        <dt>Método</dt><dd>{{ $acta['method'] }}</dd>
        <dt>Nivel</dt><dd>{{ $acta['level'] }}</dd>
        <dt>Huella SHA-256</dt><dd class="hash">{{ $acta['hash'] }}</dd>
        <dt>Folio</dt><dd>{{ $acta['folio'] }}</dd>
    </dl>

    <div class="acta-verify">
        <img src="{{ $acta['qr'] }}" alt="Código QR de la página que verifica esta acta">
        <p class="muted">Escanee el código para comprobar esta firma en línea, o abra<br><span class="hash">{{ $acta['verifyUrl'] }}</span></p>
    </div>
    </section>

    <x-slot:close>
        <p class="note">La huella corresponde al registro de esta firma: empresa, firmante, documento, texto, trazo y número único.</p>
    </x-slot:close>
</x-print.document>
