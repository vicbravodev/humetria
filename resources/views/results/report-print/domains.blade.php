@use('App\Modules\Results\Support\ReportPaper')
@php
    $rows = [];
    foreach (ReportPaper::nestDomains($results['categories'], $results['domains']) as $nested) {
        $rows[] = ['group' => $nested['category'], 'kind' => 'category'];
        foreach ($nested['domains'] as $domain) {
            $rows[] = ['group' => $domain, 'kind' => 'domain'];
        }
    }
    $scale = ReportPaper::divergingScale(array_column($rows, 'group'));
@endphp
<section id="dominios">
    <div class="head"><h2>2. Resultados por categoría y dominio</h2><span>{{ $results['answered'] }} cuestionarios</span></div>
    <p class="describe">A la derecha del eje, los cuestionarios en riesgo alto o muy alto; a la izquierda, el resto. Mientras más larga la barra derecha, más urgente.</p>
    <div class="box">
        <div class="diverging">
            <span class="heading caption">Categoría y dominio</span>
            <span class="heading right">← Nulo, bajo o medio&nbsp;</span>
            <span class="heading tone-very_high">&nbsp;Alto o muy alto →</span>
            <span class="heading right caption">% alto</span>
            @foreach ($rows as $row)
                @php($group = $row['group'])
                @php($sides = ReportPaper::sideShares($group['levels']))
                @php($category = $row['kind'] === 'category')
                @php($tone = ReportPaper::highTone((int) round($sides['high'])))
                @php($low = $sides['low'] / $scale * 100)
                @php($highWidth = $sides['high'] / $scale * 100)
                <span @class([$row['kind'], 'cat' => $category])>{{ $group['label'] }}</span>
                <span @class(['cat' => $category])><svg @class(['bar', 'thick' => $category]) viewBox="0 0 100 4" preserveAspectRatio="none" role="img" aria-label="{{ $group['label'] }}, nulo a medio">@foreach (ReportPaper::segments(array_slice($group['levels'], 0, 3)) as $segment)<rect x="{{ round(100 - $low + $segment['x'] * $low / 100, 3) }}" y="0" width="{{ round($segment['width'] * $low / 100, 3) }}" height="4" class="l{{ $segment['level'] }}"/>@endforeach</svg></span>
                <span @class(['axis', 'cat' => $category])><svg @class(['bar', 'thick' => $category]) viewBox="0 0 100 4" preserveAspectRatio="none" role="img" aria-label="{{ $group['label'] }}, alto o muy alto">@foreach (ReportPaper::segments(array_slice($group['levels'], 3), 3) as $segment)<rect x="{{ round($segment['x'] * $highWidth / 100, 3) }}" y="0" width="{{ round($segment['width'] * $highWidth / 100, 3) }}" height="4" class="l{{ $segment['level'] }}"/>@endforeach</svg></span>
                <b @class(['right', 'cat' => $category, 'tone-'.$tone => $tone !== null && ! $category])>{{ (int) round($sides['high']) }}&nbsp;%</b>
            @endforeach
        </div>
        <div class="foot">
            @include('results.report-print.legend', ['names' => array_column($levels, 'label')])
            <span class="small">Escala de 0 a {{ $scale }}&nbsp;% por lado.</span>
        </div>
    </div>
    <p class="note">Cada categoría se califica con su propia escala ({{ $report['guide'] }}, numeral {{ str_replace('Guía ', '', $report['guide']) }}.3). Por eso su porcentaje puede no coincidir con el de sus dominios.</p>
</section>
