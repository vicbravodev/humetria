@use('App\Modules\Compensation\Support\ReportPaper')
<section id="supuestos">
    <div class="head"><h2>{{ $titles['supuestos'] }}</h2></div>
    <p class="describe">Ninguna cifra va sin sus supuestos. Esto es lo que hay que saber antes de confiar en el número.</p>
    <div class="caveats">
        @foreach (ReportPaper::caveats($report) as $caveat)
            <p><b>{{ $caveat['title'] }}</b> <span class="muted">{{ $caveat['detail'] }}</span></p>
        @endforeach
    </div>
    <dl class="box long">
        @foreach ($report['assumptions'] as $assumption)
            <dt>{{ $assumption['label'] }}<span>{{ $assumption['value'] }} % al año</span></dt>
            <dd>{{ ReportPaper::assumptionSource($assumption['source']) }} · Fijado el {{ ReportPaper::longDate($assumption['set_on']) ?? $assumption['set_on'] }}.</dd>
        @endforeach
    </dl>
</section>
