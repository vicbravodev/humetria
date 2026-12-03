@use('App\Modules\Compensation\Support\ReportPaper')
@php
    $verdict = ReportPaper::verdict($report, $union);
    $figures = ReportPaper::figures($report, $union);
    $open = count(array_filter(ReportPaper::caveats($report), fn (array $caveat): bool => $caveat['open']));
@endphp
<section id="resumen" class="box summary">
    <div class="caption accent">Lo que cuesta este aumento</div>
    <p class="verdict">{{ $verdict[0] }}</p>
    @isset($verdict[1])<p class="muted">{{ $verdict[1] }}</p>@endisset
    <dl class="grid3 figures">
        @foreach (array_slice($figures, 0, 3) as $index => $figure)
            <div><dt class="caption">{{ $figure['caption'] }}</dt><dd @class(['figure', 'lead-figure' => $index === 0])>{{ $figure['value'] }}</dd><dd class="small">{{ $figure['note'] }}</dd></div>
        @endforeach
    </dl>
    @foreach (array_slice($figures, 3) as $figure)
        <p class="more">{{ $figure['caption'] }} <b>{{ $figure['value'] }}</b>. <span class="muted">{{ $figure['note'] }}.</span></p>
    @endforeach
    @if ($open > 0)
        <p class="more muted">El número tiene {{ ReportPaper::countOf($open, 'salvedad', 'salvedades') }} {{ $open === 1 ? 'que lo puede mover' : 'que lo pueden mover' }}: están en «{{ $titles['supuestos'] }}».</p>
    @endif
</section>
