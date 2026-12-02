<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use App\Modules\Recruitment\Models\Interview;
use Carbon\CarbonImmutable;

/**
 * The calendar invitation of an interview (RFC 5545), written by hand: one event with a stable UID and the sequence of the
 * interview, so a new time reaches every calendar as an update of the same event; times in UTC; lines of 75 octets at
 * most, folded without splitting a character, and CRLF. Each person gets their own file, with themselves as its only
 * attendee (iTIP asks a REQUEST for one): it never carries anyone else's address, nor a personal link. A cancelled
 * interview goes as a CANCEL of the same UID, with the sequence its cancellation raised. The organizer is always the company's
 * sender (mail.from), never who scheduled, moved or cancelled it: a calendar takes a CANCEL only from the event's organizer.
 */
final readonly class IcsInvite
{
    private const int OCTETS = 75; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    public static function for(Interview $interview, string $attendeeEmail, string $summary): string
    {
        $where = $interview->location ?? $interview->meeting_url;
        $cancelled = $interview->cancelled_at !== null;
        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Humetria//Reclutamiento//ES',
            'CALSCALE:GREGORIAN',
            $cancelled ? 'METHOD:CANCEL' : 'METHOD:REQUEST',
            'BEGIN:VEVENT',
            "UID:{$interview->id}@humetria",
            "SEQUENCE:{$interview->sequence}",
            'DTSTAMP:'.self::utc(CarbonImmutable::now()),
            'DTSTART:'.self::utc($interview->starts_at),
            'DTEND:'.self::utc($interview->ends_at),
            'SUMMARY:'.self::text($summary),
            ...($where === null ? [] : ['LOCATION:'.self::text($where)]),
            ...($interview->meeting_url === null ? [] : ["URL:{$interview->meeting_url}"]),
            'ORGANIZER;CN="'.str_replace('"', '', config()->string('mail.from.name')).'":mailto:'.config()->string('mail.from.address'),
            "ATTENDEE;ROLE=REQ-PARTICIPANT;PARTSTAT=NEEDS-ACTION;RSVP=FALSE:mailto:{$attendeeEmail}",
            $cancelled ? 'STATUS:CANCELLED' : 'STATUS:CONFIRMED',
            'END:VEVENT',
            'END:VCALENDAR',
        ];

        return implode('', array_map(self::fold(...), $lines));
    }

    private static function utc(CarbonImmutable $at): string
    {
        return $at->utc()->format('Ymd\THis\Z');
    }

    /** A TEXT value: a backslash, a semicolon, a comma and a line break escaped. */
    private static function text(string $value): string
    {
        return strtr($value, ['\\' => '\\\\', ';' => '\;', ',' => '\,', "\r\n" => '\n', "\n" => '\n', "\r" => '\n']);
    }

    /** The line ended in CRLF and cut every 75 octets; each piece after the first starts with a space. */
    private static function fold(string $line): string
    {
        $pieces = [];
        $room = self::OCTETS;

        while (strlen($line) > $room) {
            // mb_strcut never cuts a UTF-8 character in half: the piece may come out a little shorter.
            $piece = mb_strcut($line, 0, $room, 'UTF-8');
            $pieces[] = $piece;
            $line = substr($line, strlen($piece));
            $room = self::OCTETS - 1;
        }

        $pieces[] = $line;

        return implode("\r\n ", $pieces)."\r\n";
    }
}
