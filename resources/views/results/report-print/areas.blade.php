@use('App\Modules\Results\Support\ReportPaper')
@php($buckets = ['Nulo o bajo', 'Medio', 'Alto o muy alto'])
@php($colours = [1, 2, 4])
<section id="areas">
    <div class="head"><h2>3. Resultados por área</h2></div>
    <p class="describe">Calificación final por área de trabajo, agrupada en tres niveles para proteger el anonimato.</p>
    @if ($areas['visible'] === [])
        <p class="muted">Ninguna área se muestra: se necesitan al menos {{ $report['minGroup'] }} cuestionarios por área, y que el resto no se pueda deducir.</p>
    @endif
    <div class="grid2">
        @foreach ($areas['visible'] as $area)
            @php($share = (int) round(ReportPaper::shareOf(ReportPaper::highRisk($area['final']), $area['answered'])))
            @php($tone = ReportPaper::highTone($share))
            <div class="box area">
                <div class="top">
                    <div><h3>{{ $area['name'] }}</h3><span class="small">{{ $area['answered'] }} cuestionarios</span></div>
                    <div class="right"><div @class(['figure', 'tone-'.$tone => $tone !== null])>{{ $share }}&nbsp;%</div><span class="small">alto o muy alto</span></div>
                </div>
                @include('results.report-print.bar', ['counts' => ReportPaper::areaBuckets($area['final']), 'label' => $area['name'], 'colours' => $colours])
                @include('results.report-print.legend', ['names' => $buckets, 'counts' => ReportPaper::areaBuckets($area['final']), 'colours' => $colours])
            </div>
        @endforeach
        @if ($areas['hidden'] > 0)
            <div class="protected">
                <b>{{ $areas['hidden'] === 1 ? '1 área protegida' : $areas['hidden'].' áreas protegidas' }}</b>
                <p class="small">{{ ReportPaper::hiddenQuestionnaires($results['answered'], $areas) }} cuestionarios de áreas con menos de {{ $report['minGroup'] }} respuestas, o que permitirían deducirlas. No se muestran para que nadie pueda deducir resultados individuales; sí cuentan en el total.</p>
            </div>
        @endif
    </div>
</section>
