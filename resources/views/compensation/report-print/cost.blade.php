@use('App\Modules\Compensation\Support\ReportPaper')
@php
    $bars = ReportPaper::waterfall($report);
    $unchanged = ReportPaper::unchangedNote($report['concepts']);
    $row = 22;
@endphp
<section id="costo">
    <div class="head"><h2>{{ $titles['costo'] }}</h2></div>
    <p class="describe">Cada barra es lo que suma un concepto al primer año. Se apilan de arriba abajo hasta el total.</p>
    <div class="box">
        <svg class="waterfall" viewBox="0 0 600 {{ count($bars) * $row + 4 }}" role="img" aria-label="Cascada del costo del primer año por concepto">
            @foreach ($bars as $index => $bar)
                @php($y = $index * $row + 4)
                <text x="150" y="{{ $y + 12 }}" text-anchor="end">{{ $bar['label'] }}</text>
                <rect x="{{ round(160 + $bar['from'] * 320, 2) }}" y="{{ $y }}" width="{{ round(max(($bar['to'] - $bar['from']) * 320, 1), 2) }}" height="{{ $row - 8 }}" rx="2" class="{{ $bar['total'] ? 'total' : (str_starts_with($bar['value'], '-') ? 'down' : 'step') }}"/>
                @php($down = str_starts_with($bar['value'], '-'))
                @if (! $bar['total'])
                    {{-- Where the running total stands after this concept, down to the next bar. --}}
                    @php($x = round(160 + ($down ? $bar['from'] : $bar['to']) * 320, 2))
                    <line class="guide" x1="{{ $x }}" x2="{{ $x }}" y1="{{ $y + $row - 8 }}" y2="{{ $y + $row }}"/>
                @endif
                <text x="488" y="{{ $y + 12 }}" class="value">{{ $bar['value'] }}</text>
            @endforeach
        </svg>
    </div>
    <div class="box rows">
        @foreach (ReportPaper::costGroups($report) as $group)
            <div class="row3">
                <div><b>{{ $group['label'] }}</b><div class="small">{{ $group['note'] }}</div></div>
                <svg class="meter" viewBox="0 0 100 4" preserveAspectRatio="none" aria-hidden="true"><rect class="track" width="100" height="4" rx="2"/><rect class="fill" width="{{ $group['percent'] }}" height="4" rx="2"/></svg>
                <div class="num"><b>{{ $group['value'] }}</b><div class="small">{{ $group['share'] }}</div></div>
            </div>
        @endforeach
        @if ($unchanged !== null)
            <p class="small">{{ $unchanged }}</p>
        @endif
    </div>
    <p class="note">Las cuotas del IMSS incluyen enfermedad y maternidad, invalidez y vida, guarderías, riesgo de trabajo, retiro y cesantía.</p>
</section>
