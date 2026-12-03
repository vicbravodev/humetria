@use('App\Modules\Compensation\Support\ReportPaper')
@php
    $raises = ReportPaper::raiseGroups($report, $union);
    $alternative = ReportPaper::fixedAlternative($report);
@endphp
<section id="quien">
    <div class="head"><h2>{{ $titles['quien'] }}</h2></div>
    <p class="describe">Lo que recibe de más cada persona al mes, según su categoría del tabulador.</p>
    <div @class(['split' => $alternative !== null])>
        <div class="box">
            @if ($raises['groups'] === [])
                <p class="muted">Ninguna categoría se puede mostrar: o no tiene salario en el tabulador, o tiene muy pocas personas para mostrarla sin señalar a alguien.</p>
            @endif
            @foreach ($raises['groups'] as $group)
                <div class="group">
                    <h3><span>{{ $group['title'] }}</span><span class="small">{{ $group['people'] }}</span></h3>
                    <div class="rows">
                        @foreach ($group['rows'] as $row)
                            <div class="row3">
                                <div>{{ $row['label'] }}<div class="small">{{ $row['people'] }}</div></div>
                                <svg class="meter" viewBox="0 0 100 4" preserveAspectRatio="none" aria-hidden="true"><rect class="track" width="100" height="4" rx="2"/><rect class="fill" width="{{ $row['percent'] }}" height="4" rx="2"/></svg>
                                <b class="num">{{ $row['value'] }}</b>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endforeach
            <p class="small">{{ $raises['scale'] }}</p>
        </div>
        @if ($alternative !== null)
            <aside class="tip">
                <div class="caption accent">Para la negociación</div>
                <h3>Un monto fijo reparte distinto</h3>
                <p class="small">{{ $alternative }}</p>
            </aside>
        @endif
    </div>
</section>
