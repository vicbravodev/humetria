@use('App\Modules\Results\Support\ReportPaper')
@php
    $center = $report['center'];
    $intervention = $report['intervention'];
    $program = $intervention['program'];
    $written = fn (?string $text, string $hint): array => $text === null ? [$hint, true] : [$text, false];
    $e = $results['visible']
        ? 'Resumen ejecutivo y secciones 1 a 3 de este informe; detalle completo en el Anexo A.'
        : ($report['minGroup'] > 1
            ? "Se recibieron {$results['answered']} cuestionarios: menos de {$report['minGroup']}, así que no se muestran resultados para no revelar respuestas."
            : 'No se recibieron cuestionarios, así que no hay resultados que mostrar.');
    $incises = [
        ['b', 'Objetivo', $written($report['objective'], ''), false],
        ['c', 'Principales actividades realizadas en el centro', $written($report['activities'], ''), false],
        ['d', 'Método', [$report['method'], false], false],
        ['e', 'Resultados', [$e, false], false],
        ['f', 'Conclusiones', $written($report['conclusions'], 'Redacta las conclusiones a partir de los focos de la sección 1.'), $report['conclusions'] === null],
    ];
@endphp
<section id="informe">
    <div class="head"><h2>4. Informe conforme al numeral 7.7</h2></div>
    <p class="describe">Los ocho apartados que pide la NOM-035-STPS-2018 para el informe de resultados.</p>
    <div class="incises">
        <div class="incise">
            <span>7.7 a</span>
            <div>
                <h3>Datos del centro de trabajo</h3>
                <dl class="centerfacts">
                    <dt>Razón social</dt><dd>{{ $center['legalName'] }} · RFC {{ $center['rfc'] }}</dd>
                    <dt>Domicilio</dt><dd>{{ $center['address'] }}</dd>
                    <dt>Actividad principal</dt><dd>{{ $center['mainActivity'] }}</dd>
                </dl>
            </div>
        </div>
        @foreach ($incises as [$code, $title, [$text, $hint], $pending])
            <div class="incise">
                <span>7.7 {{ $code }}</span>
                <div><h3>{{ $title }}@if ($pending)<span class="badge">Pendiente de capturar</span>@endif</h3><p @class(['pre', 'muted' => $hint])>{{ $text }}</p></div>
            </div>
        @endforeach
        <div class="incise">
            <span>7.7 g</span>
            <div class="program">
                <h3>Recomendaciones y acciones de intervención @if ($report['recommendations'] === null && $intervention['state'] === 'missing')<span class="badge">Pendiente de capturar</span>@endif</h3>
                @php([$text, $hint] = $written($report['recommendations'], 'Escribe tus recomendaciones; las acciones de intervención salen del Programa.'))
                <p @class(['pre', 'muted' => $hint])>{{ $text }}</p>
                @if ($program === null)
                    <p class="muted">{{ ReportPaper::interventionText($intervention['state']) }}</p>
                @else
                    <p class="small">Programa de intervención · Estado al {{ $program->asOf }}: {{ mb_strtolower($program->state) }} ({{ $program->meter['done'] }} de {{ $program->meter['total'] }} acciones hechas){{ $program->responsible === null ? '' : ' · Responsable: '.$program->responsible }}</p>
                    <ul>
                        @foreach ($program->items as $item)
                            <li>
                                <b>{{ $item->label }}</b> <span class="muted">· {{ $item->scope }}{{ $item->level === null ? '' : ' · riesgo '.$item->level }}</span>
                                @if ($item->analysis !== null)<p class="pre">{{ $item->analysis }}</p>@endif
                                @if ($item->actions === [])
                                    <p class="small">Sin acciones registradas.</p>
                                @else
                                    <ul>
                                        @foreach ($item->actions as $action)
                                            <li class="action">
                                                <b>{{ $action->title }}</b> <span class="muted">· {{ $action->status }}{{ $action->overdue ? ' (vencida)' : '' }}</span>
                                                <div class="small">{{ $action->kind }} · {{ $action->level }}{{ $action->professional === null ? '' : ' · '.$action->professional }}</div>
                                                <div class="small">Para: {{ $action->subjects }} · {{ $action->startsOn === null ? 'hasta el '.$action->dueOn : 'del '.$action->startsOn.' al '.$action->dueOn }} · Responsable: {{ $action->responsible }}</div>
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif
                                @if ($item->followUp !== null)<p class="small"><b>Evaluación posterior:</b> {{ $item->followUp }}</p>@endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>
        <div class="incise">
            <span>7.7 h</span>
            @php([$text, $hint] = $written($responsible === null ? null : $responsible['name'].($responsible['license'] === null ? '' : ' · Cédula profesional '.$responsible['license']), 'Nombre y número de cédula profesional, en su caso.'))
            <div><h3>Datos del responsable de la evaluación @if ($responsible === null)<span class="badge">Pendiente de capturar</span>@endif</h3><p @class(['muted' => $hint])>{{ $text }}</p></div>
        </div>
    </div>
    <div class="signature">
        <p>Fecha de emisión: {{ $report['issuedOn'] }}</p>
        <div>{{ $responsible['name'] ?? 'Responsable de la evaluación' }}<br><span class="muted">Firma</span></div>
    </div>
</section>
