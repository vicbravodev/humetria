@use('App\Modules\Compensation\Support\ReportPaper')
@php
    $years = ReportPaper::years($report['projection']);
    $count = count($years['columns']);
    $slot = $count === 0 ? 0 : 600 / $count;
@endphp
<section id="anios">
    <div class="head"><h2>{{ $titles['anios'] }}</h2></div>
    <p class="describe">Lo que esta propuesta suma cada año, con los supuestos de plantilla y revisiones futuras.</p>
    <div class="split">
        <div class="box">
            <svg class="columns" viewBox="0 0 600 170" role="img" aria-label="Costo adicional por año en MXN">
                @foreach ($years['columns'] as $index => $column)
                    @php($height = $column['percent'] * 1.2)
                    @php($center = $index * $slot + $slot / 2)
                    <text x="{{ round($center, 2) }}" y="{{ round(140 - $height - 5, 2) }}" text-anchor="middle" class="value">{{ $column['value'] }}</text>
                    <rect x="{{ round($center - min(44, $slot * 0.3), 2) }}" y="{{ round(140 - $height, 2) }}" width="{{ round(min(88, $slot * 0.6), 2) }}" height="{{ round(max($height, 0.5), 2) }}" rx="2"/>
                    <text x="{{ round($center, 2) }}" y="158" text-anchor="middle">{{ $column['label'] }}</text>
                @endforeach
            </svg>
            <p class="small">Costo adicional por año (MXN).</p>
        </div>
        <aside class="box">
            <div class="caption">En {{ $count }} años</div>
            <div class="figure">{{ $years['total'] }}</div>
            <p class="small">Es una estimación. Cambia si cambian los supuestos.</p>
            <dl class="assumptions">
                @foreach ($report['assumptions'] as $assumption)<div><dt class="muted">{{ $assumption['label'] }}</dt><dd>{{ $assumption['value'] }} % al año</dd></div>@endforeach
            </dl>
        </aside>
    </div>
</section>
