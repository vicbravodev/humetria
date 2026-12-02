{{-- La línea del día on paper: SVG with presentation attributes only (the CSP allows no style attribute). --}}
<svg class="track" width="100%" height="{{ $individual ? 38 : 14 }}" role="img" aria-label="{{ $label }}: {{ $track['said'] }}">
    @foreach ($ticks as $tick)
        <line x1="{{ $tick['x'] }}%" x2="{{ $tick['x'] }}%" y1="0" y2="14" stroke="#dce5e2" stroke-width="0.75"/>
    @endforeach
    @foreach ($track['segments'] as $segment)
        @if ($segment['kind'] === 'pause')
            <line x1="{{ $segment['x'] }}%" x2="{{ $segment['x'] + $segment['width'] }}%" y1="7" y2="7" stroke="#56635f" stroke-width="1.5" stroke-dasharray="1.5 2"/>
        @elseif ($segment['kind'] === 'open')
            <rect x="{{ $segment['x'] }}%" width="{{ $segment['width'] }}%" y="3.5" height="7" fill="url(#hatch)" stroke="#56635f" stroke-width="0.75" stroke-dasharray="2 1.5"/>
        @else
            <rect x="{{ $segment['x'] }}%" width="{{ $segment['width'] }}%" y="3.5" height="7" fill="{{ ['worked' => '#0b7a6f', 'overtime' => '#d69a2d', 'excess' => '#9a3b26'][$segment['kind']] }}"/>
        @endif
    @endforeach
    @foreach ($track['marks'] as $mark)
        <svg x="{{ $mark['x'] }}%" y="7" overflow="visible" data-mark="{{ $mark['kind'] }}">
            @if ($mark['kind'] === 'offline')
                <circle r="3" fill="#fff" stroke="#14211f" stroke-width="1.5"/>
            @elseif ($mark['kind'] === 'correction')
                <path d="M0-4.5 4.5 0 0 4.5-4.5 0Z" fill="#14211f" stroke="#fff" stroke-width="1"/>
            @else
                <circle r="3.25" fill="#14211f" stroke="#fff" stroke-width="1"/>
            @endif
        </svg>
        @if ($individual)
            <text x="{{ $mark['x'] }}%" y="{{ $loop->even ? 36 : 24 }}" text-anchor="middle" class="at" data-mark-label="{{ $mark['time'] }}">{{ $mark['time'] }}</text>
        @endif
    @endforeach
</svg>
