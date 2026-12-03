<x-print.document :sheet="$sheet" :title="'Expediente del caso '.$case['reference']" :subtitle="$case['typeLabel'].' · recibido el '.$day($case['receivedOn']).' · '.$case['statusLabel']">
    <div class="banner"><b>Información confidencial.</b> Solo la ven las personas asignadas a este caso. No debe compartirse fuera de ellas.</div>

    <h2>Lo que cuenta la persona</h2>
    <p class="quote">{{ $case['description'] }}</p>
    <dl class="facts">
        <dt>Contra</dt><dd>{{ $case['kindLabel'] }}</dd>
        @if ($case['respondentText'] !== null) <dt>Sobre la persona señalada</dt><dd>{{ $case['respondentText'] }}</dd> @endif
        @if ($case['involvedText'] !== null) <dt>Personas involucradas</dt><dd>{{ $case['involvedText'] }}</dd> @endif
        @if ($case['categoryLabel'] !== null) <dt>Clasificación</dt><dd>{{ $case['categoryLabel'] }}</dd> @endif
        @if ($case['center'] !== null) <dt>Centro de trabajo</dt><dd>{{ $case['center'] }}</dd> @endif
        <dt>Cuándo ocurrió</dt><dd>{{ $case['occurredOn'] === null ? 'Sin indicar' : $day($case['occurredOn']) }}</dd>
        <dt>Cómo la presentó</dt>
        <dd>{{ $case['identity'] === 'anonymous' ? 'Anónima: no se sabe quién es. Solo se le puede responder por el canal.' : 'Confidencial: '.($case['reporterName'] ?? 'con su nombre').', '.($case['reporterContact'] ?? 'sin forma de contacto').'.' }}</dd>
        @if ($case['resolution'] !== null) <dt>Resolución</dt><dd>{{ $case['resolution'] }}</dd> @endif
    </dl>

    <h2>Plazos fijados por la empresa</h2>
    <dl class="facts">
        <dt>Acuse de recibo</dt><dd>A más tardar el {{ $day($deadlines['acknowledgeBy']) }} · {{ $deadlines['acknowledgedOn'] === null ? 'pendiente' : 'hecho el '.$day($deadlines['acknowledgedOn']) }}</dd>
        <dt>Respuesta</dt><dd>A más tardar el {{ $day($deadlines['respondBy']) }} · {{ $deadlines['closedOn'] === null ? 'pendiente' : 'hecha el '.$day($deadlines['closedOn']) }}</dd>
    </dl>

    @foreach (['Conversación con la persona' => $conversation, 'Notas internas (la persona no las ve)' => $notes] as $heading => $entries)
        <h2>{{ $heading }}</h2>
        @if ($entries === [])
            <p class="muted">Sin registros.</p>
        @else
            <table>
                <thead><tr><th class="nowrap">Cuándo</th><th class="nowrap">Quién</th><th>Texto</th></tr></thead>
                <tbody>
                    @foreach ($entries as $entry)
                        <tr><td class="nowrap">{{ $entry['when'] === null ? '' : $day($entry['when']) }} {{ $entry['time'] }}</td><td class="nowrap">{{ $entry['author'] ?? 'El sistema' }}</td><td class="text">{{ $entry['text'] }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @endforeach

    <h2>Bitácora del caso</h2>
    <p><b>Lo tienen:</b> {{ implode(', ', $access) }}</p>
    <table>
        <thead><tr><th class="nowrap">Cuándo</th><th>Qué pasó</th></tr></thead>
        <tbody>
            <tr><td class="nowrap">{{ $day($case['receivedOn']) }}</td><td>Se recibió en el canal y se asignó.</td></tr>
            @foreach ($log as $entry)
                <tr><td class="nowrap">{{ $entry['when'] === null ? '' : $day($entry['when']) }} {{ $entry['time'] }}</td><td class="text">{{ $entry['author'] ?? 'El sistema' }} {{ $entry['text'] }}</td></tr>
            @endforeach
        </tbody>
    </table>
</x-print.document>
