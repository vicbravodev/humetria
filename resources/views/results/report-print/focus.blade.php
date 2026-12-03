@use('App\Modules\Results\Support\ReportPaper')
@php
    $focus = ReportPaper::focusDomains($results['domains']);
    $ranked = ReportPaper::rankBySeverity($results['domains']);
    $strength = $ranked === [] ? null : $ranked[count($ranked) - 1];
    $exposed = ReportPaper::rankBySeverity(array_map(fn (array $area): array => [...$area, 'levels' => $area['final']], $areas['visible']))[0] ?? null;
    $categories = array_column($results['categories'], 'label', 'key');
@endphp
<section id="focos" class="page">
    <div class="head"><h2>1. Dónde actuar primero</h2><span>Ordenado por % en alto o muy alto</span></div>
    <p class="describe">Los dominios con más cuestionarios en riesgo alto o muy alto. Son el punto de partida del Programa de intervención.</p>
    @if ($focus === [])
        <p class="muted">Ningún dominio tiene cuestionarios en riesgo alto o muy alto: no hay un foco que atender primero.</p>
    @else
        <div class="grid3">
            @foreach ($focus as $index => $domain)
                @php($answered = ReportPaper::total($domain['levels']))
                @php($frequent = ReportPaper::mostFrequentLevel($domain['levels']))
                <article @class(['box', 'focus', 'first' => $index === 0])>
                    <div class="top"><span class="small">#{{ $index + 1 }}</span><span class="pill p{{ $frequent }}">Nivel más frecuente: {{ $levels[$frequent]['label'] }}</span></div>
                    <h3>{{ $domain['label'] }}</h3>
                    <div class="caption">{{ $categories[$domain['category']] ?? '' }}</div>
                    <p class="small">{{ ReportPaper::domainDescription($domain['key']) }}</p>
                    <div class="figure tone-very_high">{{ ReportPaper::percentText(ReportPaper::highRisk($domain['levels']), $answered) }}</div>
                    <div class="small">{{ ReportPaper::highRisk($domain['levels']) }} de {{ $answered }} · {{ $domain['levels'][4] ?? 0 }} en muy alto</div>
                    @include('results.report-print.bar', ['counts' => $domain['levels'], 'label' => $domain['label']])
                </article>
            @endforeach
        </div>
    @endif
    <div class="grid2">
        @if ($exposed !== null && ReportPaper::highRisk($exposed['final']) > 0)
            <div class="box callout"><span class="caption">Área más expuesta</span><span><b>{{ $exposed['name'] }}</b> · {{ ReportPaper::highRisk($exposed['final']) }} de {{ $exposed['answered'] }} en alto o muy alto</span></div>
        @endif
        @if ($strength !== null && ! in_array($strength, $focus, true))
            <div class="box callout"><span class="caption">{{ ReportPaper::strengthCaption($strength) }}</span><span><b>{{ $strength['label'] }}</b> · solo {{ ReportPaper::percentText(ReportPaper::highRisk($strength['levels']), $results['answered']) }} en alto o muy alto</span></div>
        @endif
    </div>
</section>
