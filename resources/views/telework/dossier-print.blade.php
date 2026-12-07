@php
    $day = App\Support\PrintedDocument::day(...);
    // Which block of evidence each row of table 10.3 prints; the rest are documents in force.
    $blocks = ['5.1' => 'roster', '5.1.1' => 'workplaces', '5.1.2' => 'fixed', '5.5' => 'workplaces', '5.4 y 7' => 'checklist', '5.5.1' => 'checklist', '5.7' => 'equipment', '5.9 y 8' => 'trainings', '5.11' => 'notices', '5.12' => 'committee'];
    $marital = ['single' => 'Soltero(a)', 'married' => 'Casado(a)', 'free_union' => 'Unión libre', 'separated' => 'Separado(a)', 'divorced' => 'Divorciado(a)', 'widowed' => 'Viudo(a)'];
    $personal = array_any($roster, fn (array $person): bool => array_key_exists('maritalStatus', $person));
@endphp
<x-print.document :sheet="$sheet" title="Expediente de NOM-037 para la inspección" :subtitle="$header['legalName'].' · RFC '.$header['rfc']" signed landscape>
    <p class="note">{{ $header['address'] }}</p>

    @foreach ($rows as $row)
        <h2>{{ $row['numeral'] }} · {{ $row['label'] }} — {{ $row['stateLabel'] }}</h2>
        @if ($row['detail'] !== null)<p class="muted">{{ $row['detail'] }}</p>@endif

        @if ($row['state'] === 'not_applicable')
            <p class="muted">{{ $row['numeral'] === '5.11' ? 'No aplica: nadie ha enviado un aviso de riesgo de trabajo.' : 'No aplica: nadie teletrabaja en este centro todavía.' }}</p>
        @else
            @switch($blocks[$row['numeral']] ?? 'document')
                @case('roster')
                    @if ($roster === [])
                        <p><b>Falta:</b> nadie está en el padrón vigente.</p>
                    @else
                        <table>
                            <thead><tr><th>Persona</th><th>Género</th><th>Puesto y perfil</th><th>Actividades</th><th class="nowrap">% en teletrabajo</th><th class="nowrap">Desde</th>@if ($personal)<th>Estado civil</th><th>Teléfono</th><th>Domicilio</th>@endif</tr></thead>
                            <tbody>
                                @foreach ($roster as $person)
                                    <tr>
                                        <td><b>{{ $person['name'] }}</b></td><td>{{ $person['gender'] }}</td>
                                        <td class="text">{{ $person['jobTitle'] }}@if ($person['jobProfile'] !== null)<div class="muted">{{ $person['jobProfile'] }}</div>@endif</td>
                                        <td class="text">{{ $person['activities'] ?? '—' }}</td><td class="nowrap">{{ $person['percentage'] }} %</td>
                                        <td class="nowrap">{{ $person['startedOn'] === null ? '—' : $day($person['startedOn']) }}</td>
                                        @if ($personal)
                                            <td>{{ $marital[$person['maritalStatus'] ?? ''] ?? '—' }}</td>
                                            <td class="nowrap">{{ App\Support\PhoneNumber::readable($person['contactPhone'] ?? null) ?? '—' }}</td>
                                            <td class="text">{{ $person['homeAddress'] ?? '—' }}</td>
                                        @endif
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                    @break
                @case('workplaces')
                    @if ($workplaces === [])
                        <p><b>Falta:</b> no hay lugares de trabajo registrados.</p>
                    @else
                        <table>
                            <thead><tr><th>Persona</th><th>Situación</th><th class="nowrap">Última revisión</th><th>Decisión</th><th>Método</th><th class="nowrap">Vigente hasta</th><th>Respuestas desfavorables</th><th>Nota de la Comisión</th></tr></thead>
                            <tbody>
                                @foreach ($workplaces as $place)
                                    @php($review = $place['review'])
                                    <tr>
                                        <td><b>{{ $place['person'] }}</b></td><td>{{ $place['statusLabel'] }}</td>
                                        <td class="nowrap">{{ $review === null ? 'Falta' : $day($review['decidedOn']) }}</td>
                                        <td>{{ $review['decision'] ?? '—' }}</td><td>{{ $review['method'] ?? '—' }}</td>
                                        <td class="nowrap">{{ ($review['validUntil'] ?? null) === null ? '—' : $day($review['validUntil']) }}</td>
                                        <td>{{ ($review['unfavorable'] ?? null) === null ? '—' : $review['unfavorable'] }}</td>
                                        <td class="text">{{ $review['note'] ?? '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                    @break
                @case('fixed')
                    @php($fixed = array_filter($workplaces, fn (array $place): bool => in_array($place['status'], ['valid', 'valid_with_plan'], true)))
                    @if ($fixed === [])
                        <p><b>Falta:</b> ningún lugar de trabajo validado y vigente.</p>
                    @else
                        <table>
                            <thead><tr><th>Persona</th><th>Decisión</th><th class="nowrap">Revisión</th><th class="nowrap">Vigente hasta</th></tr></thead>
                            <tbody>
                                @foreach ($fixed as $place)
                                    <tr><td><b>{{ $place['person'] }}</b></td><td>{{ $place['review']['decision'] ?? '—' }}</td><td class="nowrap">{{ $place['review'] === null ? '—' : $day($place['review']['decidedOn']) }}</td><td class="nowrap">{{ ($place['review']['validUntil'] ?? null) === null ? '—' : $day($place['review']['validUntil']) }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                    @break
                @case('checklist')
                    @if ($checklist === null)
                        <p><b>Falta:</b> la Comisión no ha publicado la lista de verificación.</p>
                    @else
                        <p>Versión {{ $checklist['version'] }} publicada el {{ $checklist['publishedOn'] === null ? '—' : $day($checklist['publishedOn']) }}.</p>
                        @forelse ($checklist['gaps'] as $gap)
                            <p>Sección {{ $gap['section'] }} sin pregunta para: {{ implode('; ', $gap['requirements']) }}.</p>
                        @empty
                            <p>Cubre todos los requisitos de los numerales 5.1.1 y 7.</p>
                        @endforelse
                        <p>{{ $evidence['checklists'] }} listas contestadas y {{ $evidence['photos'] }} fotos. Las respuestas y las fotos no se imprimen: se consultan en la aplicación.</p>
                    @endif
                    @break
                @case('equipment')
                    @if ($equipment === [])
                        <p><b>Falta:</b> nadie en el padrón tiene equipo registrado.</p>
                    @else
                        <table>
                            <thead><tr><th>Persona</th><th>Recibido</th><th>Rechazado</th><th class="nowrap">Por confirmar</th><th>Última entrega</th></tr></thead>
                            <tbody>
                                @foreach ($equipment as $item)
                                    <tr><td><b>{{ $item['person'] }}</b></td><td>{{ $item['received'] }}</td><td>{{ $item['refused'] }}</td><td>{{ $item['pending'] }}</td>
                                        <td class="text">{{ $item['lastDeliveredOn'] !== null ? $day($item['lastDeliveredOn']) : ($item['noEquipmentReason'] === null ? 'Falta' : 'Falta. Justificación de RH: '.$item['noEquipmentReason']) }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                    @break
                @case('trainings')
                    @if ($trainings === [])
                        <p>Sin capacitaciones en los últimos 12 meses.</p>
                    @else
                        <table>
                            <thead><tr><th class="nowrap">Fecha</th><th>Modalidad</th><th>Temas</th><th>Asistentes</th></tr></thead>
                            <tbody>
                                @foreach ($trainings as $training)
                                    <tr><td class="nowrap">{{ $day($training['heldOn']) }}</td><td>{{ $training['modality'] }}</td><td>{{ implode('; ', $training['topics']) }}</td><td>{{ $training['attendees'] }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                    @if ($overdue !== [])
                        <p>Capacitación vencida: {{ implode('; ', array_map(fn (array $late): string => $late['person'].' (desde el '.$day($late['dueOn']).')', $overdue)) }}.</p>
                    @endif
                    @break
                @case('notices')
                    @php($total = $notices['reviewed'] + $notices['pending'])
                    <p>{{ $total === 0 ? 'Nadie ha enviado un aviso.' : $total.' avisos: '.$notices['reviewed'].' revisados y '.$notices['pending'].' por revisar.' }}</p>
                    @if ($notices['byKind'] !== [])
                        <p>{{ implode('; ', array_map(fn (array $kind): string => $kind['label'].': '.$kind['count'], $notices['byKind'])) }}.</p>
                    @endif
                    @break
                @case('committee')
                    @if ($committee === null)
                        <p><b>Falta:</b> la Comisión no está registrada.</p>
                    @else
                        <p>Acta de constitución del {{ $day($committee['constitutedOn']) }}.</p>
                        <p>Integrantes: {{ $committee['members'] === [] ? 'sin integrantes con acceso' : implode('; ', $committee['members']) }}.</p>
                    @endif
                    @break
                @default
                    @php($found = array_values(array_filter($documents, fn (array $document): bool => $document['numeral'] === $row['numeral']))[0] ?? null)
                    @if ($found === null)
                        <p><b>Falta:</b> aún no se sube este documento.</p>
                    @else
                        <p>{{ $found['kind'] }}, versión {{ $found['version'] }} del {{ $day($found['publishedOn']) }}.</p>
                        @if ($found['coveredItems'] !== [])<p>Incisos cubiertos: {{ implode('; ', $found['coveredItems']) }}.</p>@endif
                        @if ($found['missingItems'] !== [])<p>Incisos sin cubrir: {{ implode('; ', $found['missingItems']) }}.</p>@endif
                        @if ($found['acknowledgements'] !== null)<p>Acuses de recibo: {{ $found['acknowledgements']['acknowledged'] }} de {{ $found['acknowledgements']['expected'] }}.</p>@endif
                    @endif
            @endswitch
        @endif
    @endforeach

    @if ($signatures !== null)
        <h2>Firmas</h2>
        <p>{{ $signatures }}</p>
    @endif
</x-print.document>
