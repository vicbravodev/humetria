@php($day = App\Support\PrintedDocument::day(...))
<x-print.document :sheet="$sheet" title="Reglamento interior" subtitle="Lo que dice sobre trabajar de pie: factores de riesgo, pausas y dónde están los asientos.">
    <div class="banner">{{ $notice }}</div>

    <h2>Avance</h2>
    <dl class="facts">
        <dt>Estado</dt><dd>{{ $regulation['statusLabel'] }}</dd>
        <dt>Firmado</dt><dd>{{ $regulation['signedOn'] === null ? 'Pendiente' : $day($regulation['signedOn']) }}</dd>
        <dt>Depositado</dt><dd>{{ $regulation['depositedOn'] === null ? 'Pendiente' : $day($regulation['depositedOn']).' · folio '.($regulation['depositFolio'] ?? '') }}</dd>
        <dt>Repartido</dt><dd>{{ $regulation['distributedOn'] === null ? 'Pendiente' : $day($regulation['distributedOn']) }}</dd>
    </dl>

    @foreach (['risk_factors' => 'Factores de riesgo', 'pauses' => 'Pausas', 'seat_location' => 'Ubicación y disponibilidad de los asientos', 'usage_rule' => 'Norma de uso del asiento'] as $key => $label)
        <h2>{{ $label }}</h2>
        <p class="pre">{{ $regulation['parts'][$key] }}</p>
    @endforeach
</x-print.document>
