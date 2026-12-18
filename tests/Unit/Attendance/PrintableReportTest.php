<?php

declare(strict_types=1);

use App\Modules\Attendance\Data\AuthorityRow;
use App\Modules\Attendance\Support\PrintableReport;

mutates(PrintableReport::class);

/** @param list<string> $flags */
function sheetRow(string $date, array $flags, string $person = 'p1'): AuthorityRow
{
    return new AuthorityRow($person, 'Ana López', 'Operadora', $date, '08:00', '17:00', $date, 0, 540, 480, 60, 0, 0, 'Fuerte', [], 'confirmado', 'x', $flags);
}

it('says once, with its days, a notice repeated on three days or more, instead of on every line', function (): void {
    $report = PrintableReport::of([
        sheetRow('2027-01-25', ['Horas extra en más de 4 días', 'Sin marca de fin']),
        sheetRow('2027-01-26', ['Horas extra en más de 4 días']),
        sheetRow('2027-01-27', ['Horas extra en más de 4 días']),
    ]);

    expect($report['people'][0]['recurring'])->toBe(['Horas extra en más de 4 días: lun 25 ene, mar 26 ene, mié 27 ene'])
        ->and($report['people'][0]['days'][0]['notes'])->toBe(['Sin marca de fin'])
        ->and($report['people'][0]['days'][1]['notes'])->toBe([]);
});

it('keeps a notice of one or two days on its own lines', function (): void {
    $report = PrintableReport::of([sheetRow('2027-01-25', ['Aviso']), sheetRow('2027-01-26', ['Aviso'])]);

    expect($report['people'][0]['recurring'])->toBe([])
        ->and($report['people'][0]['days'][1]['notes'])->toBe(['Aviso']);
});

/** A day away with nothing marked nor corrected (criterio 6.1, #240): no hours, no evidence, no answer of its own. */
function awayRow(string $date, string $kind, string $confirmation = ''): AuthorityRow
{
    return new AuthorityRow('p1', 'Ana López', 'Operadora', $date, null, null, null, 0, 0, 0, 0, 0, 0, '', [], $confirmation, '', [], absence: $kind);
}

it('counts a day away apart: neither among the days worked nor among those waiting for an answer (criterio 6.1)', function (): void {
    $report = PrintableReport::of([
        sheetRow('2027-01-25', []),
        awayRow('2027-01-26', 'vacation'),
        awayRow('2027-01-27', 'vacation', 'confirmado'),
        awayRow('2027-01-28', 'leave'),
    ]);

    expect($report['totals'])->toMatchArray(['days' => '1 día', 'confirmed' => '1 de 1', 'confirmedPercent' => '100 %', 'vacation' => '2 días', 'leave' => '1 día'])
        ->and($report['people'][0]['totals'])->toMatchArray(['days' => '1 día', 'confirmed' => '1 de 1', 'vacation' => '2 días', 'leave' => '1 día']);
});

it('says Vacaciones or Permiso on a day away, with no hours, evidence nor answer of its own, never the raw kind', function (): void {
    $days = PrintableReport::of([awayRow('2027-01-26', 'vacation'), awayRow('2027-01-27', 'leave'), awayRow('2027-01-28', 'leave', 'objetada')])['people'][0]['days'];

    expect($days[0])->toMatchArray(['absence' => 'Vacaciones', 'start' => '—', 'end' => '—', 'worked' => '—', 'evidence' => '', 'answer' => '', 'notes' => []])
        ->and($days[1])->toMatchArray(['absence' => 'Permiso', 'answer' => ''])
        // A day away in a week that has its answer carries it.
        ->and($days[2]['answer'])->toBe('Objetada')
        ->and(json_encode($days, JSON_THROW_ON_ERROR))->not->toContain('vacation')->not->toContain('"leave"');
});

it('keeps a day worked while away as a day worked, saying it was away', function (): void {
    $worked = new AuthorityRow('p1', 'Ana López', 'Operadora', '2027-01-26', '08:00', '12:00', '2027-01-26', 0, 240, 240, 0, 0, 0, 'Fuerte', [], 'sin confirmar', '', ['Marcó durante una ausencia'], absence: 'leave', marks: [['id' => 'm1', 'type' => 'start', 'date' => '2027-01-26', 'time' => '08:00'], ['id' => 'm2', 'type' => 'end', 'date' => '2027-01-26', 'time' => '12:00']]);
    $report = PrintableReport::of([$worked]);

    expect($report['totals'])->toMatchArray(['days' => '1 día', 'confirmed' => '0 de 1', 'leave' => '1 día'])
        ->and($report['people'][0]['days'][0])->toMatchArray(['absence' => null, 'evidence' => 'Fuerte'])
        ->and($report['people'][0]['days'][0]['notes'])->toContain('Permiso');
});

it('says the days away in one phrase, leaving out the kind with none', function (): void {
    expect(PrintableReport::of([sheetRow('2027-01-25', []), awayRow('2027-01-26', 'leave')])['totals']['away'])->toBe('1 día de permiso')
        ->and(PrintableReport::of([awayRow('2027-01-26', 'vacation'), awayRow('2027-01-27', 'vacation'), awayRow('2027-01-28', 'leave')])['totals']['away'])->toBe('2 días de vacaciones y 1 de permiso')
        ->and(PrintableReport::of([sheetRow('2027-01-25', [])])['totals']['away'])->toBe('');
});

it('says a dash where there is nothing to measure: of someone away the whole period, no days, no hours and no share confirmed', function (): void {
    $report = PrintableReport::of([awayRow('2027-01-25', 'vacation'), awayRow('2027-01-26', 'leave', 'confirmado')]);

    expect($report['totals'])->toMatchArray(['days' => '—', 'worked' => '—', 'extra' => '—', 'confirmed' => 'Nada que confirmar', 'confirmedPercent' => '—', 'away' => '1 día de vacaciones y 1 de permiso'])
        ->and($report['people'][0]['totals'])->toMatchArray(['days' => '—', 'confirmedPercent' => '—']);
});

it('names each person with the CURP of their rows, empty when the rows were not read for the authority (Cuarta III)', function (): void {
    $identified = new AuthorityRow('p1', 'Ana López', 'Operadora', '2027-01-25', '08:00', '17:00', '2027-01-25', 0, 540, 480, 60, 0, 0, 'Fuerte', [], 'confirmado', 'x', [], curp: 'HEGG560427MVZRRL04');

    expect(PrintableReport::of([$identified])['people'][0]['curp'])->toBe('HEGG560427MVZRRL04')
        ->and(PrintableReport::of([sheetRow('2027-01-25', [])])['people'][0]['curp'])->toBe('');
});
