@use('App\Modules\Compensation\Support\ReportPaper')
@php($base = ReportPaper::baseFacts($report))
<section id="calculo">
    <div class="head"><h2>{{ $titles['calculo'] }}</h2></div>
    <p class="describe">{{ $report['example'] !== null ? 'Una persona de la plantilla promedio, con el mismo cálculo que usa el total. Así se puede comprobar cada cifra.' : 'Lo que suma cada concepto a la nómina, con el mismo cálculo que usa el total. La plantilla no tiene una persona típica, así que los pasos son sumas.' }}</p>
    @if ($base !== null)
        <dl class="box base">
            @foreach ($base as $fact)<div><dt>{{ $fact['label'] }}</dt><dd>{{ $fact['value'] }}</dd></div>@endforeach
        </dl>
    @endif
    <ol class="steps">
        @foreach (ReportPaper::steps($report) as $index => $step)
            <li class="step">
                <h3><span class="n">{{ $index + 1 }}</span>{{ $step['title'] }}</h3>
                <div>
                    <dl class="lines">@foreach ($step['lines'] as $line)<div><dt>{{ $line['label'] }}</dt><dd>{{ $line['value'] }}</dd></div>@endforeach</dl>
                    <p class="result"><span class="muted">{{ $step['result']['label'] }}</span><b>{{ $step['result']['value'] }}</b></p>
                </div>
            </li>
        @endforeach
    </ol>
</section>
