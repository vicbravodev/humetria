@php($retro = fn (int $months): string => $months === 0 ? 'sin retroactivo' : ($months === 1 ? '1 mes' : "{$months} meses").' de retroactivo')
@php($mxn = fn (?string $text): string => $text === null ? '—' : $text."\u{A0}MXN")
<x-print.document :sheet="$sheet" title="Comparación de escenarios" :subtitle="'Ordenados del más barato al más caro · '.count($scenarios).' escenarios'" landscape>
    <x-slot:styles>
        .cards { display: grid; gap: 8pt; margin-top: 14pt; }
        .cards.cols-2 { grid-template-columns: repeat(2, 1fr); }
        .cards.cols-3 { grid-template-columns: repeat(3, 1fr); }
        .cards.cols-4 { grid-template-columns: repeat(4, 1fr); }
        .card { border: 0.75pt solid #dce5e2; border-radius: 6pt; padding: 9pt 11pt; break-inside: avoid; }
        .card h3 { font-size: 10.5pt; margin: 0 0 2pt; }
        .card .figure { font-size: 15pt; font-weight: 700; margin: 6pt 0 1pt; border-top: 0.75pt solid #dce5e2; padding-top: 6pt; }
        .caption { font-size: 7pt; font-weight: 600; letter-spacing: 0.06em; text-transform: uppercase; color: #56635f; }
        .accent { color: var(--primary); }
        .distance { display: grid; grid-template-columns: 1.3fr 1fr; gap: 16pt; align-items: center; border: 0.75pt solid #dce5e2; border-radius: 6pt; padding: 11pt 13pt; margin-top: 12pt; break-inside: avoid; }
        .distance h2 { margin: 2pt 0 4pt; font-size: 13pt; }
        .moves { background: #f1f5f4; border-radius: 6pt; padding: 8pt 11pt; }
        .moves h3 { font-size: 9.5pt; margin: 0 0 4pt; }
        .moves div { display: flex; justify-content: space-between; gap: 12pt; padding: 1.5pt 0; }
        .moves dd { margin: 0; font-weight: 600; }
        .num { text-align: right; white-space: nowrap; }
        tfoot { display: table-row-group; }
        tfoot td { font-weight: 600; border-bottom: 0; border-top: 1pt solid #14211f; }
    </x-slot:styles>

    <div class="cards cols-{{ count($scenarios) }}">
        @foreach ($scenarios as $scenario)
            <div class="card">
                <h3>{{ $scenario['name'] }}</h3>
                <div class="muted">{{ $scenario['raise_text_mxn'] }} · {{ $retro($scenario['retroactive_months']) }}</div>
                <div class="figure">{{ $mxn($scenario['first_year_text']) }}</div>
                <div class="caption">Primer año</div>
                @if ($scenario['above_lowest_text'] !== null)
                    <div class="muted">{{ $mxn($scenario['above_lowest_text']) }} sobre la más baja</div>
                @endif
                <div>Al año, al arranque: <b>{{ $mxn($scenario['recurring_text']) }}</b></div>
            </div>
        @endforeach
    </div>

    <section class="distance">
        <div>
            <div class="caption accent">La distancia a negociar</div>
            <h2>Entre «{{ $distance['from'] }}» y «{{ $distance['to'] }}» hay {{ $mxn($distance['first_year_text']) }} el primer año</h2>
            <p class="muted">Y {{ $mxn($distance['recurring_text']) }} al año, al arranque.{{ $distance['mostly'] === null ? '' : ' La mayor parte viene de '.$distance['mostly'].'.' }}</p>
        </div>
        <div class="moves">
            <h3>Cómo se mueve</h3>
            <dl>
                <div><dt>1 punto a sindicalizados</dt><dd>≈ {{ $mxn($moves['unionized_point_text']) }} al año</dd></div>
                @if ($moves['trusted_point_text'] !== null)
                    <div><dt>1 punto a confianza</dt><dd>≈ {{ $mxn($moves['trusted_point_text']) }} al año</dd></div>
                @endif
                <div><dt>1 mes de retroactivo</dt><dd>≈ {{ $mxn($moves['retroactive_month_text']) }}</dd></div>
            </dl>
        </div>
    </section>

    <h2>Primer año por concepto (MXN)</h2>
    <table>
        <thead>
            <tr>
                <th>Concepto</th>
                @foreach ($scenarios as $scenario)
                    <th class="num">{{ $scenario['name'] }}</th>
                @endforeach
                <th class="num">Diferencia (MXN)</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $row)
                <tr>
                    <td>{{ $row['label'] }}</td>
                    @foreach ($row['cells'] as $cell)
                        <td class="num">{{ $cell }}</td>
                    @endforeach
                    <td class="num"><b>{{ $row['difference_text'] }}</b></td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr><td>Costo del primer año</td>@foreach ($totals['first_year'] as $cell)<td class="num">{{ $cell }}</td>@endforeach<td class="num">{{ $totals['first_year_difference'] }}</td></tr>
            <tr><td>Al año, al arranque</td>@foreach ($totals['recurring'] as $cell)<td class="num">{{ $cell }}</td>@endforeach<td class="num">{{ $totals['recurring_difference'] }}</td></tr>
        </tfoot>
    </table>
    <p class="note">La diferencia es la de «{{ $distance['to'] }}» frente a «{{ $distance['from'] }}», los dos más caros. Datos agregados. Ningún monto identifica a una persona.</p>
</x-print.document>
