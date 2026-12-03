{{-- The 7.7 report on paper: everything the screen reads (ReportDocument), in its order, with its charts drawn as SVG (no
     style="": the CSP). It reads only the report the screen gets, so the minimum per group holds as on screen. --}}
@use('App\Modules\Results\Support\ReportPaper')
@php
    $results = $report['results'];
    $areas = $report['areas'];
    $guideLong = str_replace('Guía', 'Guía de referencia', $report['guide']);
    $responsible = $report['responsible'];
@endphp
<x-print.document :sheet="$sheet" title="Diagnóstico de factores de riesgo psicosocial" :subtitle="'NOM-035-STPS-2018 · '.$guideLong.' · Numeral 7.7'">
    <x-slot:styles>@include('results.report-print.styles')</x-slot:styles>

    <p class="lead">{{ $report['center']['legalName'] }} · {{ $report['center']['name'] }}</p>
    <dl class="factsrow">
        <div><dt>Periodo de aplicación</dt><dd>{{ $report['period'] }}</dd></div>
        <div><dt>Cuestionarios</dt><dd>{{ $report['participation']['answered'] }} de {{ $report['participation']['invited'] }} trabajadores</dd></div>
        <div><dt>Instrumento</dt><dd>{{ $report['guide'] }} · {{ $report['itemCount'] }} reactivos</dd></div>
        <div><dt>Elaboró</dt><dd @class(['muted' => $responsible === null])>{{ $responsible['name'] ?? 'Pendiente de capturar' }}</dd></div>
    </dl>

    @if ($results['visible'])
        @include('results.report-print.summary')
        @include('results.report-print.focus')
        @include('results.report-print.domains')
        @include('results.report-print.areas')
    @endif
    @include('results.report-print.incises')
    @include('results.report-print.annex')

    <x-slot:close>
        <p class="note">Resultados agregados y confidenciales. Ningún dato permite identificar a una persona.</p>
        @isset($sharedBy)
            <p class="note">Impreso desde un enlace que {{ $sharedBy['company'] }} compartió; vence el {{ $sharedBy['expiresAt'] }}.</p>
        @endisset
    </x-slot:close>
</x-print.document>
