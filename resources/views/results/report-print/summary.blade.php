@use('App\Modules\Results\Support\ReportPaper')
@php
    $participation = $report['participation'];
    $worst = ReportPaper::rankBySeverity($results['domains'])[0] ?? null;
    $missing = $participation['invited'] - $participation['answered'];
    $cells = ReportPaper::waffleCells($results['final'], $missing);
    $columns = ReportPaper::waffleColumns(count($cells));
    $high = ReportPaper::highRisk($results['final']);
    $kpis = [
        ['Participación', $participation['answered'], $participation['invited'], "{$participation['answered']} de {$participation['invited']} trabajadores contestaron.", false],
        ['En riesgo alto o muy alto', $high, $results['answered'], "{$high} de {$results['answered']} cuestionarios en calificación final.", true],
        ...($worst === null ? [] : [['Dominio más crítico', ReportPaper::highRisk($worst['levels']), $results['answered'], $worst['label'].' · '.ReportPaper::highRisk($worst['levels'])." de {$results['answered']} en alto o muy alto.", true]]),
    ];
@endphp
<section id="resumen">
    <div class="head"><h2>Resumen ejecutivo</h2><span>7.7 e · Resultados</span></div>
    <div class="grid3">
        @foreach ($kpis as [$caption, $value, $of, $note, $risk])
            <div class="box">
                <div class="caption">{{ $caption }}</div>
                <div @class(['figure', 'tone-very_high' => $risk && $caption === 'En riesgo alto o muy alto'])>{{ ReportPaper::percentText($value, $of) }}</div>
                <svg class="meter" viewBox="0 0 100 4" preserveAspectRatio="none" aria-hidden="true"><rect class="track" width="100" height="4" rx="2"/><rect @class(['fill' => ! $risk, 'l4' => $risk]) width="{{ round(ReportPaper::shareOf($value, $of), 3) }}" height="4" rx="2"/></svg>
                <div class="small">{{ $note }}</div>
            </div>
        @endforeach
    </div>
    <div class="box summary">
        <div>
            <div class="caption">Calificación final del cuestionario</div>
            <p class="verdict">{{ ReportPaper::riskVerdict($results['final']) }}</p>
            <p class="small">Cada cuadro es un cuestionario, calificado por sí solo.{{ $missing > 0 ? ' El cuadro vacío es quien no contestó.' : '' }}</p>
            <svg @class(['waffle', 'wide' => $columns === 20]) viewBox="0 0 {{ $columns * 12 - 2 }} {{ (int) ceil(count($cells) / $columns) * 12 - 2 }}" role="img" aria-label="{{ $results['answered'] }} cuestionarios{{ $missing > 0 ? '; '.$missing.' sin respuesta' : '' }}">
                @foreach ($cells as $index => $level)<rect x="{{ $index % $columns * 12 }}" y="{{ intdiv($index, $columns) * 12 }}" width="10" height="10" rx="2" class="{{ $level === null ? 'missing' : 'l'.$level }}"/>@endforeach
            </svg>
            @include('results.report-print.legend', ['names' => array_column($levels, 'label'), 'counts' => $results['final']])
        </div>
        <div>
            <div class="caption">Hallazgos clave</div>
            <ol class="findings">
                @foreach (ReportPaper::keyFindings($results, $areas) as $index => $finding)
                    <li class="{{ $finding['tone'] }}"><span class="n">{{ $index + 1 }}</span><div><b>{{ $finding['title'] }}</b><div class="small">{{ $finding['detail'] }}</div></div></li>
                @endforeach
            </ol>
        </div>
    </div>
</section>
