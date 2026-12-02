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
