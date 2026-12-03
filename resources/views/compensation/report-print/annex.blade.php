@use('App\Modules\Compensation\Support\ReportPaper')
@php
    $headline = $report['headline'];
    $coverage = $report['coverage'];
    $left = $coverage['total'] - $coverage['costed'];
    $mxn = fn (string $text): string => $text."\u{A0}MXN";
@endphp
<section id="anexo" class="page">
    <div class="head"><h2>{{ $titles['anexo'] }}</h2></div>
    <p class="describe">Antes y después, a 12 meses de vigencia. El cambio con retroactivo es lo que suma al primer año.</p>
    <table>
        <thead><tr><th>Concepto</th><th class="num">Antes (MXN)</th><th class="num">Después (MXN)</th><th class="num">Cambio (MXN)</th><th class="num">Con retroactivo (MXN)</th></tr></thead>
        <tbody>
            @foreach ($report['concepts'] as $concept)
                <tr><td>{{ $concept['label'] }}</td><td class="num muted">{{ $concept['before_text'] }}</td><td class="num">{{ $concept['after_text'] }}</td><td class="num">{{ $concept['delta_text'] }}</td><td class="num"><b>{{ $concept['first_year_text'] }}</b></td></tr>
            @endforeach
        </tbody>
        <tfoot><tr><td>Total</td><td class="num">{{ $headline['before_text'] }}</td><td class="num">{{ $headline['after_text'] }}</td><td class="num">{{ $headline['recurring_text'] }}</td><td class="num">{{ $headline['first_year_text'] }}</td></tr></tfoot>
    </table>
    <p class="small">{{ ReportPaper::annexNote($report) }}</p>

    <div class="box">
        <b>{{ $coverage['costed'] }} de {{ ReportPaper::countOf($coverage['total'], 'persona costeada', 'personas costeadas') }}</b>
        @if ($left === 0)
            <p class="small">Toda la plantilla activa está en el cálculo.</p>
        @else
            <p class="small">{{ ReportPaper::countOf($left, 'persona queda fuera', 'personas quedan fuera') }}: {{ ReportPaper::gapCauses($coverage['causes']) }}.</p>
            @if ($coverage['missing'] !== [])
                <p class="small">ID de la empresa: {{ implode(', ', $coverage['missing']) }}{{ $coverage['missing_more'] > 0 ? ' y '.$coverage['missing_more'].' más' : '' }}{{ $coverage['missing_without_number'] > 0 ? '. '.ReportPaper::countOf($coverage['missing_without_number'], 'más no tiene', 'más no tienen').' ID de la empresa' : '' }}.</p>
            @endif
        @endif
    </div>

    @if ($personValue)
        <h3 class="sub">Valor para la persona y costo para la empresa</h3>
        <p class="sub">Por concepto, en el primer año. El valor es bruto: no se calcula el ISR de la persona y una prestación exenta solo se señala. De cada concepto que recibe la persona ({{ $mxn($report['person_value']['person_total_text']) }}) la empresa paga {{ $mxn($report['person_value']['company_total_text']) }} con sus cuotas.</p>
        <table>
            <thead><tr><th>Concepto</th><th class="num">Valor bruto para la persona (MXN)</th><th class="num">Costo para la empresa (MXN)</th></tr></thead>
            <tbody>
                @foreach ($report['person_value']['rows'] as $row)
                    <tr><td>{{ $row['label'] }}@if ($row['exempt'])<span class="badge">Exenta de ISR</span>@endif</td><td class="num">{{ $row['person_text'] ?? '—' }}</td><td class="num">{{ $row['company_text'] }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <h3 class="sub">Mes a mes del primer año</h3>
    <p class="sub">Lo que paga la empresa cada mes desde la vigencia: la antigüedad sube sola y mueve vacaciones, prima y cuotas el mes de cada aniversario.</p>
    <table>
        <thead><tr><th>Mes</th><th class="num">Antes (MXN)</th><th class="num">Después (MXN)</th><th class="num">Cambio (MXN)</th></tr></thead>
        <tbody>
            @foreach ($report['months'] as $month)
                <tr><td>{{ ReportPaper::longDate($month['month']) ?? $month['month'] }}</td><td class="num">{{ $month['before_text'] }}</td><td class="num">{{ $month['after_text'] }}</td><td class="num">{{ $month['delta_text'] }}</td></tr>
            @endforeach
        </tbody>
    </table>

    <h3 class="sub">Proyección a {{ $scenario['horizon_years'] }} años</h3>
    <p class="sub">Cada año con los supuestos de la sección 7: la antigüedad sube sola, las tasas patronales son las de ese año y la plantilla cambia con la rotación y el crecimiento.</p>
    <table>
        <thead><tr><th>Año</th><th class="num">Antes (MXN)</th><th class="num">Después (MXN)</th><th class="num">Cambio (MXN)</th><th class="num">Retroactivo (MXN)</th></tr></thead>
        <tbody>
            @foreach ($report['projection'] as $year)
                <tr><td>Año {{ $year['year'] }} · {{ substr($year['effective_on'], 0, 4) }}</td><td class="num">{{ $year['before_text'] }}</td><td class="num">{{ $year['after_text'] }}</td><td class="num">{{ $year['delta_text'] }}</td><td class="num">{{ $year['retroactive_text'] ?? '—' }}</td></tr>
            @endforeach
        </tbody>
    </table>

    {{-- An average payroll is one row and has no dates of hire: where it weighs and the liability say nothing. --}}
    @if ($scenario['source'] !== 'average')
        <h3 class="sub">Dónde pesa</h3>
        <p class="sub">El mismo costo del primer año partido por área, por categoría y nivel y por grupo.</p>
        @foreach ([['Por área', 'Área', 'areas'], ['Por categoría y nivel', 'Categoría y nivel', 'grades'], ['Por grupo', 'Grupo', 'groups']] as [$caption, $label, $key])
            <div class="caption">{{ $caption }}</div>
            <table>
                <thead><tr><th>{{ $label }}</th><th class="num">Personas</th><th class="num">Antes (MXN)</th><th class="num">Después (MXN)</th><th class="num">Cambio (MXN)</th></tr></thead>
                <tbody>
                    @foreach ($report['cuts'][$key] as $cut)
                        <tr><td>{{ $cut['label'] }}</td><td class="num">{{ $cut['people'] }}</td><td class="num">{{ $cut['before_text'] }}</td><td class="num">{{ $cut['after_text'] }}</td><td class="num">{{ $cut['delta_text'] }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        @endforeach

        <h3 class="sub">Prima de antigüedad</h3>
        <p class="sub">Estimación de lo que se debería a hoy a {{ ReportPaper::countOf($report['seniority']['people'], 'persona', 'personas') }} con 15 años de servicio o más: 12 días por año con el salario topado a dos mínimos. Es un piso del pasivo, no una valuación actuarial (NIF D-3).</p>
        <dl class="cards3">
            @foreach ([['Antes', 'before_text'], ['Después', 'after_text'], ['Cambio', 'delta_text']] as [$label, $key])<div><dt>{{ $label }}</dt><dd>{{ $mxn($report['seniority'][$key]) }}</dd></div>@endforeach
        </dl>

        <h3 class="sub">Cuánto vale un punto</h3>
        <p class="sub">Costo del primer año, con retroactivo. El punto de salario es un 1 % más con el contrato como está; el resto mueve cada aumento de la propuesta un punto.</p>
        <dl class="cards4">
            @foreach ([['Un punto de salario', 'one_point_text'], ['La propuesta un punto abajo', 'minus_text'], ['La propuesta', 'base_text'], ['La propuesta un punto arriba', 'plus_text']] as [$label, $key])<div><dt>{{ $label }}</dt><dd>{{ $mxn($report['sensitivity'][$key]) }}</dd></div>@endforeach
        </dl>
    @endif
</section>
