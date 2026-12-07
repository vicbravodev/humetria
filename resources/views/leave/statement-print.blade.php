<x-print.document :sheet="$sheet" title="Constancia de vacaciones" subtitle="Artículo 81 de la Ley Federal del Trabajo">
    <dl class="facts certificate">
        <dt>Persona</dt><dd>{{ $statement['name'] }}</dd>
        <dt>Antigüedad</dt><dd>{{ $statement['years'] }} {{ $statement['years'] === 1 ? 'año' : 'años' }}<div class="muted">Desde el {{ $statement['startedOn'] }}</div></dd>
        <dt>Vacaciones</dt><dd>{{ $statement['days'] }} {{ $statement['days'] === 1 ? 'día' : 'días' }}</dd>
        <dt>Disfrute</dt><dd>Desde el {{ $statement['enjoyFrom'] }}; dentro de los seis meses siguientes, antes del {{ $statement['enjoyBy'] }}</dd>
        <dt>Prima</dt><dd>{{ $statement['premiumPercent'] }} % sobre los días de vacaciones</dd>
        <dt>Emitida el</dt><dd>{{ $statement['issuedOn'] }}</dd>
    </dl>

    <x-slot:close>
        <p class="note">Esta constancia la entrega la empresa cada año, como lo pide el artículo 81 de la Ley Federal del Trabajo.</p>
        <div class="sign"><div>{{ $signedLine ?? ($statement['acknowledgedOn'] === null ? 'Nombre y firma de quien recibe' : 'Recibida por '.$statement['name'].' el '.$statement['acknowledgedOn']) }}</div></div>
    </x-slot:close>
</x-print.document>
