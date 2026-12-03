@use('App\Modules\Results\Support\ReportPaper')
<section id="anexo" class="page">
    @if ($results['visible'])
        <div class="head"><h2>Anexo A. Cuestionarios por nivel de riesgo</h2></div>
        <p class="describe">Número de cuestionarios en cada nivel y su porcentaje sobre {{ $results['answered'] }}. Sin promedios.</p>
        @php($annex = [['label' => 'Calificación final', 'levels' => $results['final'], 'kind' => 'final']])
        @foreach (ReportPaper::nestDomains($results['categories'], $results['domains']) as $nested)
            @php($annex[] = ['label' => $nested['category']['label'], 'levels' => $nested['category']['levels'], 'kind' => 'category'])
            @foreach ($nested['domains'] as $domain)
                @php($annex[] = ['label' => $domain['label'], 'levels' => $domain['levels'], 'kind' => 'domain'])
            @endforeach
        @endforeach
        <table>
            <thead>
                <tr>
                    <th>Categoría / dominio</th>
                    @foreach ($levels as $index => $level)<th class="num"><span class="pill p{{ $index }}">{{ $level['label'] }}</span></th>@endforeach
                    <th class="num">Alto o muy alto</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($annex as $row)
                    @php($answered = ReportPaper::total($row['levels']))
                    @php($high = (int) round(ReportPaper::shareOf(ReportPaper::highRisk($row['levels']), $answered)))
                    @php($tone = ReportPaper::highTone($high))
                    <tr class="{{ $row['kind'] }}">
                        <td>{{ $row['label'] }}</td>
                        @foreach ($row['levels'] as $count)<td @class(['num', 'zero' => $count === 0])>{{ $count }}<span class="pc">{{ ReportPaper::percentText($count, $answered) }}</span></td>@endforeach
                        <td @class(['num', 'tone-'.$tone => $tone !== null])><b>{{ $high }}&nbsp;%</b></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
    <div class="whole">
    @if ($results['visible'])
        <div class="head"><h2>Anexo B. Necesidad de acción por nivel</h2></div>
        <p class="describe">Criterios para la toma de acciones, tal como los establece la {{ $guideLong }}.</p>
    @else
        <div class="head"><h2>Anexo. Necesidad de acción por nivel</h2></div>
        <p class="describe">Criterios para la toma de acciones, tal como los establece la norma.</p>
    @endif
    <dl class="scale">
        @foreach ($levels as $index => $level)
            <div><dt><span class="pill p{{ $index }}">{{ $level['label'] }}</span></dt><dd>{{ $level['action'] }}</dd></div>
        @endforeach
    </dl>
    </div>
</section>
