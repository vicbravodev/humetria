{{-- A certificate that a standard does not apply to a work center (rediseño v2, decisiones A2 y D6), as one formal sheet: the
     standard, the company and the center, what was declared (the slot), when and by whom, and the line for the signature of who
     declares, or, once they signed it with their key, the level and folio of its acta (spec «Firma por documento» §7). Its
     folio comes from the printing; it never names who printed it. --}}
@props(['sheet', 'standard', 'center', 'declaredOn', 'declaredBy', 'acta' => null])
<x-print.document :sheet="$sheet" title="Constancia de que la norma no aplica" :subtitle="$standard">
    <dl class="facts certificate">
        <dt>Empresa</dt><dd>{{ $center['legalName'] }} · RFC {{ $center['rfc'] }}</dd>
        <dt>Centro de trabajo</dt><dd>{{ $center['name'] }}<div class="muted">{{ $center['address'] }}</div></dd>
        <dt>Declarado el</dt><dd>{{ $declaredOn }}</dd>
        <dt>Declaró</dt><dd>{{ $declaredBy ?? 'Una persona que ya no tiene cuenta' }}</dd>
    </dl>
    <p class="statement">{{ $slot }}</p>

    <x-slot:close>
        <p class="note">Si esto cambia, se contesta de nuevo en Humetría y la ruta de la norma empieza en ese centro. Esta constancia guarda la declaración tal como se hizo, con su fecha.</p>
        @if ($acta === null)
            <div class="sign"><div>Nombre y firma de quien declara</div></div>
        @else
            <p class="note">{{ $acta['levelLabel'] }} por {{ $declaredBy ?? 'quien declaró' }} el {{ $acta['signedAt'] }} · folio {{ $acta['folio'] }}. Esta acta de firma se verifica con su folio y su código QR.</p>
        @endif
    </x-slot:close>
</x-print.document>
