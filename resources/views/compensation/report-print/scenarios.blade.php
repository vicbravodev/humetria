@use('App\Modules\Compensation\Support\ReportPaper')
@use('App\Support\Mxn')
@php
    $headline = $report['headline'];
    $impact = $report['impact'];
    $point = 'Cada punto de aumento al salario cuesta '.$report['sensitivity']['one_point_text']."\u{A0}MXN en el primer año, con las cuotas incluidas.";
    $ladderRows = ReportPaper::scenarioRows(array_map(fn (array $rung): array => ['name' => $rung['current'] ? $rung['raise_text'].' (esta)' : $rung['raise_text'], 'raise' => $rung['raise_text'], 'cents' => $rung['first_year_cents'], 'growth_bp' => $rung['payroll_growth_bp'], 'per_person_cents' => $rung['per_person_month_cents'], 'current' => $rung['current']], $report['ladder']));
    $otherRows = [
        ['name' => $scenario['name'].' (esta)', 'raise' => $scenario['raise_text'], 'cents' => $headline['first_year_cents'], 'growth_bp' => $impact['payroll_growth_bp'], 'per_person_cents' => $impact['per_person_month_cents'], 'current' => true],
        ...array_map(fn (array $other): array => ['name' => $other['name'], 'raise' => $other['raise_text'], 'cents' => $other['first_year_cents'], 'growth_bp' => $other['payroll_growth_bp'], 'per_person_cents' => $other['per_person_month_cents'], 'current' => false], $report['others']),
    ];
    usort($otherRows, fn (array $a, array $b): int => $a['cents'] <=> $b['cents']);
    $otherRows = $others ? ReportPaper::scenarioRows($otherRows) : [];
@endphp
<section id="frente">
    <div class="head"><h2>{{ $titles['frente'] }}</h2></div>
    <p class="describe">Costo del primer año, cuánto sube de verdad la nómina y cuánto cuesta por persona. Tu propuesta está resaltada.</p>
    @foreach (array_filter([['Si el aumento fuera distinto', $ladderRows, true], ['Tus otras propuestas', $otherRows, false]], fn (array $table): bool => $table[1] !== []) as [$caption, $rows, $withPoint])
        <h3 class="sub">{{ $caption }}</h3>
        <table>
            <thead><tr><th>Escenario</th><th>Primer año (MXN)</th><th class="num">Nómina sube</th><th class="num">Por persona al mes (MXN)</th></tr></thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr @class(['current' => $row['current']])>
                        <td>{{ $row['name'] }}@if (! str_starts_with($row['name'], $row['raise']))<div class="small">{{ $row['raise'] }}</div>@endif</td>
                        <td><b>{{ $row['cost'] }}</b><svg class="meter" viewBox="0 0 100 4" preserveAspectRatio="none" aria-hidden="true"><rect class="track" width="100" height="4" rx="2"/><rect class="{{ $row['current'] ? 'fill' : 'muted-fill' }}" width="{{ $row['percent'] }}" height="4" rx="2"/></svg></td>
                        <td class="num">{{ $row['growth'] }}</td>
                        <td class="num">{{ $row['perPerson'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        @if ($withPoint)<p class="small">{{ $point }}</p>@endif
    @endforeach
    @if (! $ladder)<p class="small">{{ $point }}</p>@endif
</section>
