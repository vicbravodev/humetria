@php
    $title = $individual && $report['people'] !== [] ? 'Registro de jornada de '.$report['people'][0]['name'] : 'Reporte de asistencia para la autoridad';
@endphp
<!DOCTYPE html>
<html lang="es-MX">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ $title }} · {{ $center }} · {{ $period }}</title>
        @fonts
        <style nonce="{{ Vite::cspNonce() }}">
            :root { color-scheme: light; --primary: #0b7a6f; }
            * { box-sizing: border-box; }
            @page {
                size: letter landscape;
                margin: 14mm 12mm;
                @top-left { content: "{!! $running !!}"; font: 7pt system-ui, sans-serif; color: #56635f; }
                @bottom-left { content: 'Hecho con Humetría'; font: 7pt system-ui, sans-serif; color: #56635f; }
                @bottom-right { content: 'Página ' counter(page) ' de ' counter(pages); font: 7pt system-ui, sans-serif; color: #56635f; }
            }
            @page :first { @top-left { content: none; } }
            body { font: 9pt/1.35 Figtree, system-ui, sans-serif; color: #14211f; background: #fff; margin: 0; padding: 24px; font-variant-numeric: tabular-nums; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
            main { max-width: 1060px; margin: 0 auto; }
            .actions { margin-bottom: 20px; }
            button { font: inherit; font-size: 14px; padding: 10px 18px; cursor: pointer; }
            header { display: flex; justify-content: space-between; align-items: flex-end; gap: 24px; border-bottom: 2pt solid var(--primary); padding-bottom: 8pt; }
            .logo { display: block; height: 21pt; width: auto; max-width: 150pt; object-fit: contain; object-position: left; margin-bottom: 3pt; }
            svg .worked { fill: var(--primary); }
            /* Overtime is told apart by its outline too: a company's accent may be close to amber or red. */
            svg .overtime { fill: #d69a2d; stroke: #14211f; stroke-width: 0.6; }
            svg .excess { fill: #9a3b26; stroke: #14211f; stroke-width: 1.2; }
            h1 { font-size: 19pt; line-height: 1.15; margin: 1pt 0; }
            h2 { font-size: 11pt; margin: 14pt 0 6pt; break-after: avoid; }
            .muted { color: #56635f; }
            small { display: block; font-size: 7.5pt; color: #56635f; }
            .meta { display: grid; grid-template-columns: auto auto; gap: 1pt 10pt; text-align: right; font-size: 8pt; margin: 0; }
            .meta dt { color: #56635f; }
            .meta dd { margin: 0; font-weight: 600; }
            .identity { display: grid; grid-template-columns: repeat(3, 1fr); border: 0.75pt solid #dce5e2; border-radius: 5pt; margin-top: 10pt; }
            .identity div { padding: 5pt 10pt; border-left: 0.75pt solid #dce5e2; }
            .identity div:first-child { border-left: 0; }
            .identity span { display: block; font-size: 7.5pt; }
            .identity b { display: block; font-size: 9.5pt; }
            .missing { color: #b3261e; }
            .facts { display: grid; grid-template-columns: repeat(4, 1fr); border: 0.75pt solid #dce5e2; border-radius: 5pt; margin-top: 10pt; }
            .facts div { padding: 5pt 10pt; border-left: 0.75pt solid #dce5e2; }
            .facts div:first-child { border-left: 0; }
            .facts b { display: block; font-size: 15pt; }
            table { width: 100%; border-collapse: collapse; table-layout: fixed; margin-top: 8pt; }
            thead { display: table-header-group; }
            tbody { break-inside: avoid; }
            tr { break-inside: avoid; }
            th { text-align: left; font-size: 7.5pt; font-weight: 600; color: #56635f; border-bottom: 1pt solid #14211f; padding: 3pt 4pt; vertical-align: bottom; }
            td { font-size: 8.5pt; border-bottom: 0.5pt solid #dce5e2; padding: 2.5pt 4pt; vertical-align: top; overflow-wrap: break-word; }
            td.line, th.line { padding-left: 8pt; padding-right: 8pt; }
            tr.person td { background: #f1f5f4; border-top: 0.75pt solid #aebcb8; padding: 4pt; }
            tr.recurring td { font-size: 8pt; color: #7a5714; }
            td ul { margin: 0; padding: 0; list-style: none; }
            .c-day { width: 8.5%; } .c-times { width: 10%; } .c-line { width: 24%; } .c-pause { width: 5%; } .c-hours { width: 9%; } .c-extra { width: 13%; } .c-level { width: 7%; } .c-notes { width: 15%; } .c-week { width: 8.5%; }
            /* Each kind of overtime of a day reads whole, on its own line. */
            .extra div { white-space: nowrap; }
            td.nowrap { white-space: nowrap; }
            body.individual .c-notes { width: 12%; } body.individual .c-line { width: 28%; } body.individual .c-level { width: 6%; }
            body.individual td { padding-top: 4pt; padding-bottom: 4pt; }
            svg.track { display: block; overflow: visible; }
            svg text { font-size: 7pt; fill: #56635f; }
            svg text.at { fill: #14211f; font-weight: 600; }
            .close { break-inside: avoid; margin-top: 10pt; }
            .keys { display: flex; flex-wrap: wrap; gap: 4pt 16pt; font-size: 8pt; margin-bottom: 8pt; }
            .keys span { display: inline-flex; align-items: center; gap: 4pt; }
            .levels { display: grid; grid-template-columns: repeat(4, 1fr); gap: 10pt; font-size: 8pt; margin: 0; }
            .levels dt { font-weight: 700; }
            .levels dd { margin: 0; }
            .rules { padding-left: 11pt; font-size: 7.5pt; margin: 8pt 0 0; columns: 2; column-gap: 18pt; }
            .rules li { break-inside: avoid; margin-bottom: 2pt; }
            .sign { display: grid; grid-template-columns: 1fr 1fr; gap: 60pt; margin-top: 34pt; text-align: center; font-size: 8pt; }
            .sign div { border-top: 0.75pt solid #14211f; padding-top: 4pt; }
            @media print {
                body { padding: 0; }
                main { max-width: none; }
                .actions { display: none; }
            }
        </style>
        @if ($brand?->css !== null)
            <style nonce="{{ Vite::cspNonce() }}">{!! $brand->css !!}</style>
        @endif
    </head>
    <body class="{{ $individual ? 'individual' : '' }}">
        <svg width="0" height="0" aria-hidden="true"><defs><pattern id="hatch" width="4" height="4" patternUnits="userSpaceOnUse" patternTransform="rotate(45)"><rect width="1.5" height="4" fill="#56635f"/></pattern></defs></svg>
        <main>
            <div class="actions"><button type="button" id="print">Imprimir o guardar como PDF</button></div>
            <header>
                <div>
                    @if ($brand?->logo !== null)
                        <img class="logo" src="{{ $brand->logo->url }}" alt="{{ $brand->name }}" width="{{ $brand->logo->width }}" height="{{ $brand->logo->height }}">
                    @endif
                    <div class="muted">{{ $company }} · {{ $center }}</div>
                    <h1>{{ $title }}</h1>
                    {{-- One person's post goes under the title: in a card a long one would make the row of figures taller. --}}
                    <div class="muted">Registro electrónico de jornada · LFT art. 132, fr. XXXIV{{ $individual && $report['people'] !== [] ? ' · '.$report['people'][0]['jobTitle'].' · CURP '.($report['people'][0]['curp'] === '' ? 'sin registrar' : $report['people'][0]['curp']) : '' }}</div>
                </div>
                <dl class="meta">
                    <dt>Folio</dt><dd>{{ $folio }}</dd>
                    <dt>Periodo</dt><dd>{{ $period }}</dd>
                    <dt>Generado</dt><dd>{{ $generatedAt }} · {{ $generatedBy }}</dd>
                    <dt>Zona</dt><dd>{{ $timezone }}</dd>
                </dl>
            </header>
            {{-- Who the employer is (Disposiciones de la STPS, Cuarta II): with the RFC it is enough; without a registration it says so. --}}
            <section class="identity">
                <div><span class="muted">Patrón · razón social</span><b>{{ $employer->legalName }}</b></div>
                <div><span class="muted">RFC · registro patronal del IMSS</span><b>{{ $employer->rfc }} · {{ $registration }}</b></div>
                <div><span class="muted">Centro de trabajo</span><b>{{ $employer->name }}</b><small>{{ $employer->address }}</small></div>
            </section>
            <section class="facts">
                @if ($individual && $report['people'] !== [])
                    <div><span class="muted">Días con registro</span><b>{{ $report['totals']['days'] }}</b><small>En el periodo</small></div>
                @else
                    <div><span class="muted">Con registro</span><b>{{ $report['totals']['people'] }}</b><small>{{ $report['totals']['days'] }}</small></div>
                @endif
                <div><span class="muted">Horas trabajadas</span><b>{{ $report['totals']['worked'] }}</b><small>{{ $report['totals']['ordinary'] }} ordinarias</small></div>
                <div><span class="muted">De ellas, extra</span><b>{{ $report['totals']['extra'] }}</b><small>Doble {{ $report['totals']['double'] }} · triple {{ $report['totals']['triple'] }}</small></div>
                <div><span class="muted">Días confirmados</span><b>{{ $report['totals']['confirmedPercent'] }}</b><small>{{ $report['totals']['confirmed'] }}</small></div>
            </section>
            @if ($report['totals']['away'] !== '')
                <p class="muted">Aparte: {{ $report['totals']['away'] }}, que no cuentan como días con registro ni esperan conformidad.</p>
            @endif
            @if ($report['people'] === [])
                <p>Nadie marcó en este centro en esas fechas.</p>
            @else
                <table>
                    <colgroup><col class="c-day"><col class="c-times"><col class="c-line"><col class="c-pause"><col class="c-hours"><col class="c-extra"><col class="c-level"><col class="c-notes"><col class="c-week"></colgroup>
                    <thead>
                        <tr>
                            <th>Día</th><th>Inicio – fin</th>
                            <th class="line">Línea del día
                                <svg width="100%" height="9" overflow="visible" aria-hidden="true">@foreach ($report['ticks'] as $tick)<text x="{{ $tick['x'] }}%" y="8" text-anchor="middle">{{ $tick['label'] }}</text>@endforeach</svg>
                            </th>
                            <th>Pausas</th><th>Horas</th><th>Extra</th><th>Evidencia</th><th>Correcciones y avisos</th><th>Semana</th>
                        </tr>
                    </thead>
                    @foreach ($report['people'] as $person)
                        <tbody>
                            @unless ($individual)
                                <tr class="person">
                                    <td colspan="3"><b>{{ $person['name'] }}</b> · CURP @if ($person['curp'] === '')<span class="missing">Sin registrar</span>@else{{ $person['curp'] }}@endif · {{ $person['jobTitle'] }}</td>
                                    @if ($person['onlyAway'])
                                        <td colspan="6"><b>Sin días con registro</b> · {{ $person['totals']['away'] }}</td>
                                    @else
                                        <td colspan="6"><b>{{ $person['totals']['worked'] }}</b> en {{ $person['totals']['days'] }} · extra doble {{ $person['totals']['double'] }} · extra triple {{ $person['totals']['triple'] }} · confirmados {{ $person['totals']['confirmed'] }}@if ($person['totals']['away'] !== '') · {{ $person['totals']['away'] }}@endif</td>
                                    @endif
                                </tr>
                            @endunless
                            @if ($person['recurring'] !== [])
                                <tr class="recurring"><td colspan="9">@foreach ($person['recurring'] as $notice)<div>▲ {{ $notice }}</div>@endforeach</td></tr>
                            @endif
                            @foreach ($person['days'] as $day)
                                <tr>
                                    <td class="nowrap"><b>{{ $day['date'] }}</b></td>
                                    @if ($day['absence'] !== null)
                                        {{-- A day away with nothing marked (criterio 6.1): why the person did not mark, no times nor line. --}}
                                        <td class="nowrap muted">—</td>
                                        <td class="line"><b>{{ $day['absence'] }}</b></td>
                                    @else
                                        <td class="nowrap">{{ $day['start'] }} – {{ $day['end'] }}</td>
                                        <td class="line">@include('attendance.print-track', ['track' => $day['track'], 'ticks' => $report['ticks'], 'label' => $day['date'], 'individual' => $individual])</td>
                                    @endif
                                    <td>{{ $day['breaks'] }}</td>
                                    <td class="nowrap"><b>{{ $day['worked'] }}</b></td>
                                    <td class="extra">
                                        @if ($day['double'] === '—' && $day['triple'] === '—') — @endif
                                        @if ($day['double'] !== '—') <div>{{ $day['double'] }} <span class="muted">doble</span></div> @endif
                                        @if ($day['triple'] !== '—') <div>{{ $day['triple'] }} <span class="muted">triple</span></div> @endif
                                    </td>
                                    <td>{{ $day['evidence'] }}</td>
                                    <td>@if ($day['notes'] === []) <span class="muted">—</span> @else <ul>@foreach ($day['notes'] as $note)<li>{{ $note }}</li>@endforeach</ul> @endif</td>
                                    <td>{{ $day['answer'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    @endforeach
                </table>
            @endif
            <div class="close">
                <h2>Cómo leer este reporte</h2>
                <div class="keys">
                    <span><svg width="22" height="8"><rect class="worked" width="22" height="7"/></svg> Trabajado</span>
                    <span><svg width="22" height="8"><rect class="overtime" x="0.5" y="0.5" width="21" height="6"/></svg> Tiempo extra</span>
                    <span><svg width="22" height="8"><rect class="excess" x="0.5" y="0.5" width="21" height="6"/></svg> Extra de un día de más de 12 h</span>
                    <span><svg width="22" height="8"><line x1="0" x2="22" y1="4" y2="4" stroke="#56635f" stroke-width="1.5" stroke-dasharray="1.5 2"/></svg> Pausa</span>
                    <span><svg width="22" height="8"><rect width="22" height="7" fill="url(#hatch)"/></svg> Falta una marca: sin entrada o sin salida</span>
                    <span><svg width="8" height="8"><circle cx="4" cy="4" r="3.25" fill="#14211f"/></svg> Marca</span>
                    <span><svg width="8" height="8"><circle cx="4" cy="4" r="3" fill="#fff" stroke="#14211f" stroke-width="1.5"/></svg> Marca sin conexión</span>
                    <span><svg width="9" height="9"><path d="M4.5 0 9 4.5 4.5 9 0 4.5Z" fill="#14211f"/></svg> Corrección</span>
                </div>
                <dl class="levels">
                    <div><dt>Fuerte</dt><dd>Completa para su modo: marcó con el QR dentro de una zona o, en un centro en campo, con su ubicación dentro de la precisión de la política.</dd></div>
                    <div><dt>Media</dt><dd>Solo cumplió una de las dos pruebas, o marcó en campo sin una ubicación precisa.</dd></div>
                    <div><dt>Básica</dt><dd>Marcó en remoto o desde un navegador de confianza.</dd></div>
                    <div><dt>Corregida</dt><dd>RH o la persona la corrigió; la original se conserva.</dd></div>
                </dl>
                <ul class="rules">
                    <li>La evidencia de un día es la de su marca más débil. Un día es de la fecha de su inicio y del centro donde empezó.</li>
                    <li>Aparecen los días con marcas y, sin horas ni evidencia, cada día de vacaciones o permiso aprobado es una fila que dice «Vacaciones» o «Permiso» (nunca el tipo de permiso): no cuenta entre los días con registro ni espera conformidad. Un día sin marcas ni ausencia no aparece, aunque su horario lo programe.</li>
                    <li>El tiempo extra de un día es lo trabajado sobre lo programado ese día; lo ordinario que pasa del máximo semanal del año también es extra, y lo trabajado en día de descanso va aparte. El tope semanal de extra se paga doble y lo que lo rebasa, triple.</li>
                    <li>Las marcas no se editan ni se borran: cada corrección dice qué cambió, su motivo y si la pidió la persona o la hizo RH; la marca original queda guardada.</li>
                    <li>«Marcó en campo» es un día de un centro que marca en campo: ahí no se pide zona ni QR y se guarda la ubicación de cada marca.</li>
                    <li>«De visita en …» es una marca hecha en otro centro habilitado para la persona: informa, no es un aviso. De quien marca en varios centros, su semana completa va en el reporte de su centro base, a la hora de ese centro, y no aparece en el del centro que visitó.</li>
                    <li>«Regresó a trabajar» es un día con otra entrada después de una jornada cerrada con su salida: informa, no es un aviso, y el reporte nunca dice el motivo.</li>
                    <li>Una marca sin conexión llegó después. Cuenta a la hora que declaró la persona, acotada por lo que el servidor comprueba (su boleto, sus otras marcas y la hora en que llegó); si pasaron más de 4 h entre su boleto y su llegada queda señalada para que RH la revise primero.</li>
                    <li>Las horas se reparten con el horario vigente de cada persona al generar el reporte.</li>
                    <li>«Sin confirmar» es una semana que la persona no respondió: el silencio no es conformidad.</li>
                </ul>
                <div class="sign"><div>Representante de la empresa · nombre y firma</div><div>Recibió · nombre, cargo, fecha y firma</div></div>
            </div>
        </main>
        <script nonce="{{ Vite::cspNonce() }}">document.getElementById('print').addEventListener('click', () => window.print());</script>
    </body>
</html>
