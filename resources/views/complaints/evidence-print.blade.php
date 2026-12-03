@php
    $count = fn (int $n, string $one, string $many): string => $n.' '.($n === 1 ? $one : $many);
    $minimum = $summary['minimum'];
@endphp
<x-print.document :sheet="$sheet" title="Mecanismo seguro y confidencial para quejas y denuncias" subtitle="NOM-035-STPS-2018, numerales 8.1 b y 10.2" signed>
    <p class="note">Evidencia de que la empresa dispone del mecanismo. No incluye el contenido de ningún caso.</p>

    <h2>El mecanismo</h2>
    <dl class="facts">
        <dt>Dirección del canal</dt><dd>{{ $channel['url'] ?? 'Todavía no está activo' }}</dd>
        <dt>Disponible desde</dt><dd>{{ $channel['publishedOn'] === null ? '—' : App\Support\PrintedDocument::day($channel['publishedOn']) }}</dd>
        <dt>Qué recibe</dt><dd>{{ implode('; ', array_column($types, 'label')) }}</dd>
        <dt>Cómo puede presentarse</dt><dd>Anónima o confidencial, con referencia y clave para dar seguimiento</dd>
        <dt>Acuse de recibo</dt><dd>Dentro de {{ $count($channel['acknowledgeWithinDays'], 'día', 'días') }} (plazo que se fija la empresa)</dd>
        <dt>Respuesta</dt><dd>Dentro de {{ $count($channel['resolveWithinDays'], 'día', 'días') }} (plazo que se fija la empresa)</dd>
        <dt>Conservación</dt><dd>{{ $count($channel['retentionMonths'], 'mes', 'meses') }} después del cierre; después se borra el contenido y queda un esqueleto sin datos personales</dd>
    </dl>

    <h2>Procedimiento por escrito</h2>
    <p class="quote">{{ $channel['procedure'] }}</p>

    <h2>Quién lo atiende</h2>
    <p>{{ $count($handlers['count'], 'persona designada', 'personas designadas') }}. {{ $handlers['independent'] ? 'Al menos una es ajena a recursos humanos y a la dirección.' : 'Ninguna es ajena a recursos humanos y a la dirección.' }}</p>
    <table>
        <thead><tr><th>Contra quién</th><th class="nowrap">Lo recibirían</th><th class="nowrap">Estado</th></tr></thead>
        <tbody>
            @foreach ($coverage as $row)
                <tr><td>{{ $row['label'] }}</td><td class="nowrap">{{ $count($row['count'], 'persona', 'personas') }}</td><td class="nowrap"><b>{{ $row['count'] > 0 ? 'Cubierto' : 'Falta' }}</b></td></tr>
            @endforeach
        </tbody>
    </table>

    <x-slot:close>
        <h2>Casos recibidos: {{ $summary['total'] ?? 'menos de '.$minimum }}</h2>
        <p class="muted">{{ $minimum > 1 ? 'Una cifra menor a '.$minimum.' no se muestra, y a veces tampoco la de al lado, para que no se pueda deducir quién usó el canal.' : 'La empresa no fijó un mínimo de personas por grupo: el resultado de un grupo muy pequeño podría permitir identificar respuestas.' }} Los casos que ya se purgaron cuentan.</p>
        @foreach (['Por tipo' => $summary['byType'], 'Por estatus' => $summary['byStatus']] as $heading => $cells)
            <table>
                <thead><tr><th>{{ $heading }}</th><th class="nowrap">Casos</th></tr></thead>
                <tbody>
                    @foreach ($cells as $cell)
                        <tr><td>{{ $cell['label'] }}</td><td class="nowrap">{{ $cell['count'] ?? 'menos de '.$minimum }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        @endforeach
    </x-slot:close>
</x-print.document>
