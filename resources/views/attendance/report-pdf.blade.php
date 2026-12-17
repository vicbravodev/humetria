<!DOCTYPE html>
<html lang="es-MX">
    <head>
        <meta charset="utf-8">
        <title>Registro electrónico de la jornada laboral · {{ $title }} · {{ $period }}</title>
        {{-- Laid out by dompdf on the server: tables only (no flex nor grid), DejaVu Sans for every accent and dash. --}}
        <style>
            @page { margin: 16mm 12mm 18mm; }
            * { box-sizing: border-box; }
            body { font-family: 'DejaVu Sans', sans-serif; font-size: 7.5pt; line-height: 1.3; color: #14211f; margin: 0; }
            .muted { color: #56635f; }
            .head { width: 100%; border-collapse: collapse; border-bottom: 1.5pt solid #0b7a6f; margin-bottom: 8pt; }
            .head td { vertical-align: bottom; padding: 0 0 6pt; }
            h1 { font-size: 15pt; margin: 0 0 2pt; }
            .meta { border-collapse: collapse; margin-left: auto; }
            .meta td { padding: 0 0 1pt 8pt; text-align: right; font-size: 7pt; }
            .meta td.value { font-weight: bold; }
            .identity { width: 100%; border-collapse: collapse; border: 0.75pt solid #dce5e2; margin-bottom: 8pt; }
            .identity td { width: 33.3%; padding: 5pt 8pt; vertical-align: top; border-left: 0.75pt solid #dce5e2; }
            .identity span { display: block; font-size: 6.5pt; color: #56635f; }
            .identity strong { font-size: 8.5pt; }
            table.days { width: 100%; border-collapse: collapse; table-layout: fixed; }
            .days th { text-align: left; font-size: 6.5pt; color: #56635f; border-bottom: 1pt solid #14211f; padding: 3pt; }
            .days td { border-bottom: 0.5pt solid #dce5e2; padding: 2.5pt 3pt; vertical-align: top; word-wrap: break-word; }
            .days tr { page-break-inside: avoid; }
            .days tr.person td { background: #f1f5f4; border-top: 0.75pt solid #aebcb8; padding: 4pt 3pt; }
            .days tr.recurring td { color: #7a5714; }
            .missing { color: #b3261e; }
            .c-day { width: 9%; } .c-times { width: 11%; } .c-pause { width: 6%; } .c-hours { width: 9%; } .c-extra { width: 12%; } .c-level { width: 8%; } .c-notes { width: 35%; } .c-week { width: 10%; }
            .close { margin-top: 10pt; page-break-inside: avoid; font-size: 7pt; }
            .digest { font-family: 'DejaVu Sans Mono', monospace; font-size: 6.5pt; }
            .foot { position: fixed; bottom: -9mm; left: 0; font-size: 6.5pt; color: #56635f; }
        </style>
    </head>
    <body>
        <div class="foot">Hecho con Humetría · folio {{ $folio }} · huella de los datos {{ substr($digest, 0, 16) }}…</div>
        <table class="head">
            <tr>
                <td>
                    <h1>Registro electrónico de la jornada laboral</h1>
                    <div class="muted">LFT art. 132, fr. XXXIV · Disposiciones de la STPS (DOF 16/12/2026)</div>
                </td>
                <td>
                    <table class="meta">
                        <tr><td class="muted">Folio</td><td class="value">{{ $folio }}</td></tr>
                        <tr><td class="muted">Periodo</td><td class="value">{{ $period }}</td></tr>
                        <tr><td class="muted">Generado</td><td class="value">{{ $generatedAt }}{{ $generatedBy === null ? '' : ' · '.$generatedBy }}</td></tr>
                        <tr><td class="muted">Zona</td><td class="value">{{ $timezone }}</td></tr>
                    </table>
                </td>
            </tr>
        </table>
        @foreach ($sections as $section)
            @php(['employer' => $employer, 'registration' => $registration, 'report' => $report] = $section)
            <table class="identity">
                <tr>
                    <td style="border-left: 0"><span>Patrón · razón social</span><strong>{{ $employer->legalName }}</strong></td>
                    <td><span>RFC · registro patronal del IMSS</span><strong>{{ $employer->rfc }} · {{ $registration }}</strong></td>
                    <td><span>Centro de trabajo</span><strong>{{ $employer->name }}</strong><br><span>{{ $employer->address }}</span></td>
                </tr>
            </table>
            @if ($report['people'] === [])
                <p>{{ $empty }}</p>
            @else
                <table class="days">
                    <thead>
                        <tr><th class="c-day">Día</th><th class="c-times">Inicio – fin</th><th class="c-pause">Pausas</th><th class="c-hours">Horas</th><th class="c-extra">Extra</th><th class="c-level">Evidencia</th><th class="c-notes">Incidencias, correcciones y avisos</th><th class="c-week">Semana</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($report['people'] as $person)
                            <tr class="person">
                                <td colspan="8">
                                    <strong>{{ $person['name'] }}</strong> ·
                                    CURP @if ($person['curp'] === '')<span class="missing">Sin registrar</span>@else{{ $person['curp'] }}@endif ·
                                    {{ $person['jobTitle'] }} ·
                                    {{ $person['totals']['worked'] }} en {{ $person['totals']['days'] }} · confirmados {{ $person['totals']['confirmed'] }}
                                </td>
                            </tr>
                            @foreach ($person['recurring'] as $notice)
                                <tr class="recurring"><td colspan="8">{{ $notice }}</td></tr>
                            @endforeach
                            @foreach ($person['days'] as $day)
                                <tr>
                                    <td>{{ $day['date'] }}</td>
                                    @if ($day['absence'] !== null)
                                        <td colspan="5">{{ $day['absence'] }}</td>
                                    @else
                                        <td>{{ $day['start'] }} – {{ $day['end'] }}</td>
                                        <td>{{ $day['breaks'] }}</td>
                                        <td>{{ $day['worked'] }}</td>
                                        <td>@if ($day['double'] !== '—'){{ $day['double'] }} doble @endif @if ($day['triple'] !== '—'){{ $day['triple'] }} triple @endif @if ($day['double'] === '—' && $day['triple'] === '—')—@endif</td>
                                        <td>{{ $day['evidence'] }}</td>
                                    @endif
                                    <td>{{ implode(' · ', $day['notes']) }}</td>
                                    <td>{{ $day['absence'] === null ? $day['answer'] : '' }}</td>
                                </tr>
                            @endforeach
                        @endforeach
                    </tbody>
                </table>
            @endif
            <div class="close">
                <p>Totales del centro: {{ $report['totals']['people'] }} · {{ $report['totals']['worked'] }} trabajadas ({{ $report['totals']['ordinary'] }} ordinarias, extra doble {{ $report['totals']['double'] }}, triple {{ $report['totals']['triple'] }}) · días confirmados {{ $report['totals']['confirmed'] }}.</p>
            </div>
        @endforeach
        <p class="muted">Huella de los datos (SHA-256 del mismo reporte descargado en JSON): <span class="digest">{{ $digest }}</span></p>
    </body>
</html>
