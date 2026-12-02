<!DOCTYPE html>
<html lang="es-MX">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Registro de jornada · {{ $center }} · {{ $period }}</title>
        <style nonce="{{ Vite::cspNonce() }}">
            :root { color-scheme: light; }
            @page {
                size: letter landscape;
                margin: 12mm 10mm 14mm;
                @bottom-left { content: 'Registro de jornada · LFT art. 132-XXXIV'; font: 8pt system-ui, sans-serif; color: #555; }
                @bottom-right { content: 'Página ' counter(page) ' de ' counter(pages); font: 8pt system-ui, sans-serif; color: #555; }
            }
            body { font: 10pt/1.4 system-ui, sans-serif; color: #111; background: #fff; margin: 0; padding: 24px; }
            main { max-width: 1040px; margin: 0 auto; }
            .actions { margin-bottom: 20px; }
            button { font: inherit; font-size: 14px; padding: 10px 18px; cursor: pointer; }
            header { border-bottom: 2px solid #111; padding-bottom: 10px; }
            .company { font-size: 10pt; font-weight: 600; text-transform: uppercase; letter-spacing: .06em; }
            h1 { font-size: 18pt; line-height: 1.2; margin: 2px 0 8px; }
            dl { display: flex; flex-wrap: wrap; gap: 4px 28px; margin: 0; }
            dt { font-size: 8pt; text-transform: uppercase; letter-spacing: .05em; color: #555; }
            dd { margin: 0; font-weight: 600; }
            .figures { display: grid; grid-template-columns: repeat(6, 1fr); border: 1px solid #999; margin: 14px 0 18px; }
            .figures > div { padding: 8px 10px; border-left: 1px solid #999; }
            .figures > div:first-child { border-left: 0; }
            .figures b { display: block; font-size: 13pt; font-variant-numeric: tabular-nums; }
            .figures span { font-size: 8pt; color: #555; }
            section { margin-bottom: 18px; break-inside: avoid; }
            h2 { font-size: 12pt; margin: 0; break-after: avoid; }
            h2 small { font-size: 10pt; font-weight: 400; color: #444; }
            .summary { margin: 2px 0 6px; font-size: 9pt; color: #333; break-after: avoid; }
            .recurring { margin: 0 0 6px; padding: 5px 8px 5px 22px; border: 1px solid #999; font-size: 9pt; break-after: avoid; }
            table { width: 100%; border-collapse: collapse; font-variant-numeric: tabular-nums; }
            thead { display: table-header-group; }
            tr { break-inside: avoid; }
            th { text-align: left; font-size: 8pt; text-transform: uppercase; letter-spacing: .03em; border-bottom: 1.5px solid #111; padding: 4px 5px; vertical-align: bottom; }
            td { font-size: 9pt; border-bottom: 1px solid #bbb; padding: 5px; vertical-align: top; white-space: nowrap; }
            td.notes { white-space: normal; width: 30%; }
            td.notes ul { margin: 0; padding-left: 12px; }
            .none { color: #666; }
            .legend { break-inside: avoid; border-top: 2px solid #111; padding-top: 10px; font-size: 9pt; }
            .legend p { margin: 0 0 5px; }
            .signatures { display: flex; gap: 48px; margin-top: 36px; }
            .signatures div { flex: 1; border-top: 1px solid #111; padding-top: 4px; font-size: 9pt; }
            @media print {
                body { padding: 0; }
                main { max-width: none; }
                .actions { display: none; }
            }
        </style>
    </head>
    <body>
        <main>
            <div class="actions"><button type="button" id="print">Imprimir o guardar como PDF</button></div>
            <header>
                <div class="company">{{ $company }}</div>
                <h1>Registro electrónico de jornada</h1>
                <dl>
                    <div><dt>Centro de trabajo</dt><dd>{{ $center }}</dd></div>
                    <div><dt>Periodo</dt><dd>{{ $period }}</dd></div>
                    <div><dt>Zona horaria</dt><dd>{{ $timezone }}</dd></div>
                    <div><dt>Generado</dt><dd>{{ $generatedAt }} · {{ $generatedBy }}</dd></div>
                </dl>
            </header>
            <div class="figures">
                <div><b>{{ $report['totals']['people'] }}</b><span>con registro</span></div>
                <div><b>{{ $report['totals']['days'] }}</b><span>registrados</span></div>
                <div><b>{{ $report['totals']['worked'] }}</b><span>trabajadas</span></div>
                <div><b>{{ $report['totals']['ordinary'] }}</b><span>ordinarias</span></div>
                <div><b>{{ $report['totals']['double'] }} · {{ $report['totals']['triple'] }}</b><span>extra doble · triple</span></div>
                <div><b>{{ $report['totals']['confirmed'] }}</b><span>días de semanas confirmadas</span></div>
            </div>
            @forelse ($report['people'] as $person)
                <section>
                    <h2>{{ $person['name'] }} <small>· {{ $person['jobTitle'] }}</small></h2>
                    <p class="summary">{{ $person['totals']['days'] }} · Trabajadas {{ $person['totals']['worked'] }} · Ordinarias {{ $person['totals']['ordinary'] }} · Extra doble {{ $person['totals']['double'] }} · Extra triple {{ $person['totals']['triple'] }} · Confirmados {{ $person['totals']['confirmed'] }}</p>
                    @if ($person['recurring'] !== [])
                        <ul class="recurring">@foreach ($person['recurring'] as $notice)<li>{{ $notice }}</li>@endforeach</ul>
                    @endif
                    <table>
                        <thead>
                            <tr><th>Día</th><th>Entrada</th><th>Salida</th><th>Pausas</th><th>Trabajado</th><th>Ordinario</th><th>Extra doble</th><th>Extra triple</th><th>Evidencia</th><th>Semana</th><th>Observaciones</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($person['days'] as $day)
                                <tr>
                                    <td><strong>{{ $day['date'] }}</strong></td>
                                    <td>{{ $day['start'] }}</td>
                                    <td>{{ $day['end'] }}</td>
                                    <td>{{ $day['breaks'] }}</td>
                                    <td><strong>{{ $day['worked'] }}</strong></td>
                                    <td>{{ $day['ordinary'] }}</td>
                                    <td>{{ $day['double'] }}</td>
                                    <td>{{ $day['triple'] }}</td>
                                    <td>{{ $day['evidence'] }}</td>
                                    <td>{{ $day['answer'] }}</td>
                                    <td class="notes">
                                        @if ($day['notes'] === [])
                                            <span class="none">—</span>
                                        @else
                                            <ul>@foreach ($day['notes'] as $note)<li>{{ $note }}</li>@endforeach</ul>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </section>
            @empty
                <p>Nadie marcó en este centro en esas fechas.</p>
            @endforelse
            <div class="legend">
                <p><strong>Cómo leerlo.</strong> Los días sin marcas no aparecen. Las horas se dividen con el horario vigente de cada persona al generar el documento; el tiempo extra es lo trabajado por encima de lo programado ese día.</p>
                <p><strong>Evidencia</strong> (la de la marca más débil del día): <em>Fuerte</em>, código de la pantalla y ubicación dentro de la zona; <em>Media</em>, uno de los dos; <em>Básica</em>, sin ninguno de los dos; <em>Corregida</em>, el día tiene una marca corregida o agregada, con su motivo en Observaciones.</p>
                <p><strong>Semana</strong>: la respuesta de la persona a su semana completa; un día sin respuesta dice «Sin confirmar».</p>
                <div class="signatures"><div>Entrega (nombre y firma)</div><div>Recibe (nombre y firma)</div><div>Fecha</div></div>
            </div>
        </main>
        <script nonce="{{ Vite::cspNonce() }}">document.getElementById('print').addEventListener('click', () => window.print());</script>
    </body>
</html>
