@php($day = App\Support\PrintedDocument::day(...))
<x-print.document :sheet="$sheet" title="Expediente de Ley Silla para la inspección" :subtitle="$header['legalName'].' · RFC '.$header['rfc']" signed>
    <p class="note">{{ $header['address'] }}</p>

    <h2>Requisitos</h2>
    <table>
        <thead><tr><th class="nowrap">Núm.</th><th>Requisito y lo registrado</th><th class="nowrap">Estado</th></tr></thead>
        <tbody>
            @foreach ($rows as $row)
                <tr>
                    <td class="nowrap">{{ $row['number'] }}</td>
                    <td>
                        <b>{{ $row['label'] }}</b>
                        @foreach ($row['lines'] as $line)
                            <div>{{ $line['text'] }}{{ $line['date'] === null ? '' : ' · '.$day($line['date']) }}</div>
                        @endforeach
                    </td>
                    <td class="nowrap"><b>{{ $row['stateLabel'] }}</b></td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <h2>Niveles de riesgo de las personas evaluadas</h2>
    <p>Bajo {{ $levels['low'] }} · Medio {{ $levels['medium'] }} · Alto {{ $levels['high'] }}</p>
    @if ($signatures !== null)
        <p>{{ $signatures }}</p>
    @endif

    @if ($documents !== [])
        <h2>Documentos</h2>
        <table>
            <thead><tr><th class="nowrap">Fecha</th><th class="nowrap">Tipo</th><th>Título</th><th class="nowrap">Incisos</th></tr></thead>
            <tbody>
                @foreach ($documents as $document)
                    <tr><td class="nowrap">{{ $day($document['documentOn']) }}</td><td class="nowrap">{{ $document['kindLabel'] }}</td><td class="text">{{ $document['title'] }}</td><td class="nowrap">{{ $document['incisos'] === [] ? '—' : implode(', ', $document['incisos']) }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <x-slot:close>
        <h2>Solo dentro de la aplicación</h2>
        <p class="muted">Esto no se imprime porque el expediente puede salir del sistema: se consulta en Humetría.</p>
        <p>{{ implode(' · ', array_map(fn (array $link): string => $link['label'].' ('.$link['count'].')', $links)) }}</p>
        <p class="note">{{ $fineNote }}</p>
    </x-slot:close>
</x-print.document>
