<ul class="legend">
    @foreach ($names as $index => $name)
        <li><svg viewBox="0 0 6 6" aria-hidden="true"><rect width="6" height="6" rx="1.5" class="l{{ ($colours ?? null)[$index] ?? $index }}"/></svg>{{ $name }}@isset($counts) <b>{{ $counts[$index] ?? 0 }}</b>@endisset</li>
    @endforeach
</ul>
