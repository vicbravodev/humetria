@php($states = ['done' => 'Completo', 'partial' => 'En curso', 'missing' => 'Falta', 'not_applicable' => 'No aplica'])
<x-print.document :sheet="$sheet" title="Expediente NOM-035 para la inspección" :subtitle="$center['address'] !== '' ? $center['address'] : 'Factores de riesgo psicosocial en el trabajo'" signed>
    <p class="note">{{ $readyOnly ? 'Solo incluye lo que el centro puede mostrar; lo que falta no aparece.' : 'Incluye lo que el centro tiene y lo que falta, marcado como pendiente.' }}</p>

    <h2>Requisitos de la tabla de inspección</h2>
    @if ($rows === [])
        <p>Todavía no hay nada que mostrar.</p>
    @else
        <table>
            <thead><tr><th class="nowrap">Numeral</th><th>Requisito</th><th class="nowrap">Estado</th></tr></thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr>
                        <td class="nowrap">{{ $row['numeral'] }}</td>
                        <td>
                            <b>{{ $row['title'] }}</b>
                            @if ($row['detail'] !== null)<div class="muted">{{ $row['detail'] }}</div>@endif
                            @if ($row['fact'] !== null)<div>{{ $row['fact'] }}</div>@endif
                            @if ($row['evidence'] !== null)<div>Evidencia: {{ $row['evidence']['label'] }}</div>@endif
                        </td>
                        <td class="nowrap"><b>{{ $states[$row['state']] }}</b></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <x-slot:close>
        <p class="note">Es un orden de lo registrado en Humetría, no una constancia de cumplimiento ante la autoridad.</p>
    </x-slot:close>
</x-print.document>
