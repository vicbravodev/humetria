<?php

declare(strict_types=1);

use App\Modules\Recruitment\Models\Interview;
use App\Modules\Recruitment\Support\IcsInvite;
use Carbon\CarbonImmutable;
use Tests\TestCase;

uses(TestCase::class);

mutates(IcsInvite::class);

/** An interview as the invitation reads it, never saved: the invitation reads nothing from the database. */
function icsInterview(array $attributes = []): Interview
{
    return Interview::factory()->make([
        'id' => '5b0c3f8e-2a4d-4c61-9f7e-8d2b1a6e4c90',
        'tenant_id' => 'tenant',
        'application_id' => 'application',
        'pipeline_stage_id' => 'stage',
        'starts_at' => CarbonImmutable::parse('2026-12-01 18:00:00', 'UTC'),
        'ends_at' => CarbonImmutable::parse('2026-12-01 19:00:00', 'UTC'),
        'location' => 'Av. Las Torres 1200, General Escobedo; Nuevo León',
        'meeting_url' => null,
        'sequence' => 0,
        ...$attributes,
    ]);
}

/** @return list<string> the lines of the calendar once unfolded */
function icsLines(string $ics): array
{
    return explode("\r\n", rtrim(str_replace("\r\n ", '', $ics), "\r\n"));
}

/** @return array<string, string> the value of each property by name, without its parameters */
function icsProperties(string $ics): array
{
    $found = [];

    foreach (icsLines($ics) as $line) {
        [$name, $value] = explode(':', $line, 2);
        $found[explode(';', $name)[0]] ??= $value;
    }

    return $found;
}

it('ics parses', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-28 15:30:05', 'UTC'));
    config(['mail.from.address' => 'avisos@humetria.mx', 'mail.from.name' => 'Hume"tría']);
    $ics = IcsInvite::for(icsInterview(), 'oscar@example.com', 'Entrevista para Técnico de mantenimiento eléctrico en Aceros del Norte');
    $lines = icsLines($ics);
    $found = icsProperties($ics);

    expect($ics)->toEndWith("\r\n")
        ->and(preg_match('/(?<!\r)\n/', $ics))->toBe(0)
        ->and($lines[0])->toBe('BEGIN:VCALENDAR')
        ->and(end($lines))->toBe('END:VCALENDAR')
        ->and($lines)->toContain('VERSION:2.0', 'METHOD:REQUEST', 'BEGIN:VEVENT', 'END:VEVENT')
        ->and($found['PRODID'])->not->toBe('')
        ->and($found['UID'])->toBe('5b0c3f8e-2a4d-4c61-9f7e-8d2b1a6e4c90@humetria')
        ->and($found['SEQUENCE'])->toBe('0')
        ->and($found['DTSTAMP'])->toBe('20261128T153005Z')
        ->and($found['DTSTART'])->toBe('20261201T180000Z')
        ->and($found['DTEND'])->toBe('20261201T190000Z')
        // Always the company's sender, never who scheduled it: a calendar takes a CANCEL only from the organizer of the event.
        ->and($lines)->toContain('ORGANIZER;CN="Humetría":mailto:avisos@humetria.mx')
        ->and($found['SUMMARY'])->toBe('Entrevista para Técnico de mantenimiento eléctrico en Aceros del Norte')
        // A comma and a semicolon of an address are escaped, as RFC 5545 asks of a TEXT.
        ->and($found['LOCATION'])->toBe('Av. Las Torres 1200\, General Escobedo\; Nuevo León')
        // iTIP asks a REQUEST for an attendee: only the person this file goes to, never anyone else.
        ->and($lines)->toContain('ATTENDEE;ROLE=REQ-PARTICIPANT;PARTSTAT=NEEDS-ACTION;RSVP=FALSE:mailto:oscar@example.com')
        ->and(substr_count($ics, 'ATTENDEE'))->toBe(1);
});

it('folds each line at 75 octets without splitting a character, and unfolds back to what it was', function (): void {
    $summary = 'Entrevista para Técnico de mantenimiento eléctrico de la planta de Apodaca, turno nocturno, en Aceros del Norte (Ñuño)';
    $ics = IcsInvite::for(icsInterview(), 'oscar@example.com', $summary);

    foreach (explode("\r\n", rtrim($ics, "\r\n")) as $line) {
        expect(strlen($line))->toBeLessThanOrEqual(75)
            ->and(mb_check_encoding($line, 'UTF-8'))->toBeTrue();
    }

    expect(icsProperties($ics)['SUMMARY'])->toBe(str_replace(',', '\,', $summary))
        ->and(substr_count($ics, "\r\n "))->toBeGreaterThan(0);
});

it('takes the link of a remote interview as its location and its URL', function (): void {
    $ics = IcsInvite::for(icsInterview(['location' => null, 'meeting_url' => 'https://meet.example.com/abc-defg-hij']), 'oscar@example.com', 'Entrevista');

    expect(icsProperties($ics)['LOCATION'])->toBe('https://meet.example.com/abc-defg-hij')
        ->and(icsProperties($ics)['URL'])->toBe('https://meet.example.com/abc-defg-hij');
});

it('carries the sequence of the interview, so a calendar takes a new time as an update of the same event', function (): void {
    $found = icsProperties(IcsInvite::for(icsInterview(['sequence' => 3]), 'oscar@example.com', 'Entrevista'));

    expect($found['SEQUENCE'])->toBe('3')
        ->and($found['UID'])->toBe('5b0c3f8e-2a4d-4c61-9f7e-8d2b1a6e4c90@humetria');
});

it('escapes a backslash and a line break of a text', function (): void {
    $found = icsProperties(IcsInvite::for(icsInterview(['location' => "Planta 2\\B\nPuerta 3"]), 'oscar@example.com', 'Entrevista'));

    expect($found['LOCATION'])->toBe('Planta 2\\\\B\\nPuerta 3');
});

it('fills each folded line to exactly 75 octets, and each continuation to 74 after its space', function (): void {
    $ics = IcsInvite::for(icsInterview(), 'oscar@example.com', str_repeat('a', 200));
    $lines = explode("\r\n", $ics);
    $first = array_search(true, array_map(fn (string $line): bool => str_starts_with($line, 'SUMMARY:'), $lines), true);

    expect(strlen($lines[$first]))->toBe(75)
        ->and(strlen($lines[$first + 1]))->toBe(75)
        ->and($lines[$first + 1][0])->toBe(' ');
});
