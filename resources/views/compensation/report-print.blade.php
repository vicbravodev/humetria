{{-- The report of impact of a scenario on paper: everything the screen reads (ReportBody), in its order, with what folds on
     screen printed open and its charts drawn as SVG (no style="": the CSP). It reads only the report the screen gets, so a
     link's report keeps its groups folded and names nobody. --}}
@use('App\Modules\Compensation\Support\ReportPaper')
@php
    $scenario = $report['scenario'];
    $roster = $scenario['source'] !== 'average';
    $ladder = $report['ladder'] !== [];
    $others = $report['others'] !== [];
    $titles = ReportPaper::titles($roster, $ladder, $others);
    $personValue = $union && $sharedBy === null;
@endphp
<x-print.document :sheet="$sheet" :title="$scenario['name']" :subtitle="$union ? 'Reporte de impacto · Propuesta del sindicato' : 'Reporte de impacto · Compensación'">
    <x-slot:styles>@include('compensation.report-print.styles')</x-slot:styles>

    <p class="lead">{{ ReportPaper::subtitle($report, $company) }}</p>
    @if ($sharedBy !== null)
        <p class="banner">{{ ReportPaper::sharedNotice($report, $company, $sharedBy['expiresAt'], $sharedBy['minimum']) }}</p>
    @endif
    <p class="note">Importes en pesos mexicanos (MXN).</p>

    @include('compensation.report-print.summary')
    @include('compensation.report-print.cost')
    @include('compensation.report-print.steps')
    @if ($roster)
        @include('compensation.report-print.raises')
    @endif
    @if ($ladder || $others)
        @include('compensation.report-print.scenarios')
    @endif
    @include('compensation.report-print.years')
    <section>
        <div class="head"><h2>{{ $titles['evaluar'] }}</h2></div>
        <p class="describe">El costo no es lo único que decide. Antes de cerrar, conviene revisar estos puntos.</p>
        <div class="box grid2 points">
            @foreach (ReportPaper::EVALUATION_POINTS as [$title, $detail])
                <div><b>{{ $title }}</b><p class="small">{{ $detail }}</p></div>
            @endforeach
        </div>
    </section>
    @include('compensation.report-print.caveats')
    @include('compensation.report-print.annex')

    <x-slot:close>
        <p class="note">Datos agregados. Ningún monto identifica a una persona.</p>
    </x-slot:close>
</x-print.document>
