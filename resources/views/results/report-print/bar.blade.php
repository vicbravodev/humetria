@use('App\Modules\Results\Support\ReportPaper')
{{-- A bar of counts by level, from Nulo at the left: each level as wide as its share. `from` is the level of the first count;
     `levels` maps each count to its colour class (the three of an area). --}}
<svg @class(['bar', $class ?? '']) viewBox="0 0 100 4" preserveAspectRatio="none" role="img" aria-label="{{ $label }}">@foreach (ReportPaper::segments($counts, $from ?? 0) as $segment)<rect x="{{ round($segment['x'], 3) }}" y="0" width="{{ round($segment['width'], 3) }}" height="4" class="l{{ ($colours ?? null)[$segment['level']] ?? $segment['level'] }}"/>@endforeach</svg>
