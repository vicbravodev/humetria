<x-print.document :sheet="$sheet" title="Expediente de difusión" :subtitle="$dossier['header']['legalName'].' · Política de prevención, difusión y resultados (NOM-035, numerales 5.1, 5.7 y 7.8)'" signed>
    <h2>Requisitos</h2>
    <table>
        <thead><tr><th class="nowrap">Numeral</th><th>Requisito</th><th class="nowrap">Estado</th></tr></thead>
        <tbody>
            @foreach ($dossier['requirements'] as $requirement)
                <tr><td class="nowrap">{{ $requirement['numeral'] }}</td><td>{{ $requirement['label'] }}@if ($requirement['detail'] !== null)<div class="muted">{{ $requirement['detail'] }}</div>@endif</td><td class="nowrap"><b>{{ $requirement['state']['label'] }}</b></td></tr>
            @endforeach
        </tbody>
    </table>

    <h2>Política de prevención (5.1)</h2>
    @if ($dossier['policy'] === null)
        <p>Sin política publicada para este centro.</p>
    @else
        <p>Versión {{ $dossier['policy']['version'] }}, publicada el {{ $dossier['policy']['publishedOn'] }}. Declara los incisos {{ $dossier['policy']['covers'] === [] ? 'ninguno' : implode(', ', $dossier['policy']['covers']) }} del numeral 5.1.</p>
    @endif
    @if ($dossier['acknowledgments'] !== null)
        <p>Acuses de lectura (no los pide la norma): {{ $dossier['acknowledgments']['confirmed'] }} de {{ $dossier['acknowledgments']['active'] }} {{ $dossier['acknowledgments']['active'] === 1 ? 'persona activa' : 'personas activas' }}.</p>
    @endif
    @if ($dossier['levels'] !== null)
        <p>{{ $dossier['levels'] }}. Cada acta de firma se verifica con su folio y su código QR.</p>
    @endif

    <h2>Medios físicos de difusión (10.2)</h2>
    @if ($dossier['records'] === [])
        <p>Ninguno registrado.</p>
    @else
        <table>
            <thead><tr><th class="nowrap">Fecha</th><th class="nowrap">Medio</th><th class="nowrap">Cubrió</th><th>Nota</th></tr></thead>
            <tbody>
                @foreach ($dossier['records'] as $record)
                    <tr><td class="nowrap">{{ $record['doneOn'] }}</td><td class="nowrap">{{ $record['mediumLabel'] }}</td><td class="nowrap">{{ implode(', ', $record['items']) }}</td><td class="text">{{ $record['note'] ?? '—' }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <h2>Página de las personas</h2>
    @if ($dossier['link'] === null)
        <p>Sin enlace creado.</p>
    @else
        <p>Enlace {{ mb_strtolower($dossier['link']['state']['label']) }}, creado el {{ $dossier['link']['createdOn'] }}{{ $dossier['link']['expiresOn'] === null ? ', sin vencimiento.' : ', abre hasta el '.$dossier['link']['expiresOn'].'.' }}</p>
    @endif

    <h2>Contenidos del numeral 5.7</h2>
    <table>
        <thead><tr><th class="nowrap">Inciso</th><th>Contenido</th><th>De dónde sale</th></tr></thead>
        <tbody>
            @foreach ($dossier['contents'] as $block)
                <tr><td class="nowrap">{{ $block['inciso'] }})</td><td>{{ $block['label'] }}</td><td>{{ $block['sources'] === [] ? 'Sin información publicada' : implode('; ', array_map(fn (array $source): string => $source['publishedOn'] === null ? $source['origin'] : $source['origin'].' ('.$source['publishedOn'].')', $block['sources'])) }}</td></tr>
            @endforeach
        </tbody>
    </table>

    <x-slot:close>
    <h2>Resultados para las personas (7.8)</h2>
    @if ($dossier['results'] === null)
        <p>Ninguno publicado.</p>
    @else
        <p>Evaluación cerrada el {{ $dossier['results']['closedOn'] }}, publicada el {{ $dossier['results']['publishedOn'] }}{{ $dossier['results']['state'] === 'below_minimum' ? ' (sin cifras: pocas respuestas).' : '.' }}</p>
    @endif

    <p class="note">{{ $dossier['note'] }}</p>
    </x-slot:close>
</x-print.document>
