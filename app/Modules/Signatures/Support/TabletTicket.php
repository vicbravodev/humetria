<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Support;

use App\Modules\Signatures\Data\SignableDocument;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * The ticket of the next step at the center's tablet (the screen remembers nobody): random, handed out only after a badge and
 * its PIN verified, kept by its hash alone, bound to the screen and the badge, good once and for `signatures.tablet_reading_seconds` (the
 * time to read a document; the screen itself closes after `tablet_idle_seconds` without a touch).
 * The ticket of an opened document is also bound to what was shown (its kind, reference and fingerprint): signing takes only that
 * one, so a person never signs a text other than the one they read. Spending it is atomic: of two requests with the same
 * ticket only one gets it.
 */
final class TabletTicket
{
    /**
     * @param  array{kind: string, reference: string, fingerprint: string}|null  $shown  the document shown (`showing`), if any
     */
    public static function issue(string $kioskId, string $badgeId, ?array $shown = null): string
    {
        $ticket = Str::random(40);
        Cache::put(self::key($ticket), ['kiosk' => $kioskId, 'badge' => $badgeId, 'shown' => $shown], self::seconds());

        return $ticket;
    }

    /**
     * What a ticket keeps of a document shown: its kind, its reference and its fingerprint.
     *
     * @return array{kind: string, reference: string, fingerprint: string}
     */
    public static function showing(SignableDocument $document): array
    {
        return ['kind' => $document->kind, 'reference' => $document->reference, 'fingerprint' => self::fingerprint($document)];
    }

    /**
     * The badge of the ticket (and the document it was given for, if any), spent now, when it is good at this screen; null
     * otherwise.
     *
     * @return array{badge: string, shown: array{kind: string, reference: string, fingerprint: string}|null}|null
     */
    public static function spend(string $ticket, string $kioskId): ?array
    {
        $key = self::key($ticket);
        $held = Cache::get($key);

        // The spent marker lives as long as the ticket it guards.
        if (! is_array($held) || ($held['kiosk'] ?? null) !== $kioskId || ! is_string($held['badge'] ?? null) || ! Cache::add($key.':spent', true, self::seconds())) {
            return null;
        }

        Cache::forget($key);

        return ['badge' => $held['badge'], 'shown' => self::shown($held['shown'] ?? null)];
    }

    /** What the person reads and the acta freezes: the title, the text (as the manifest reads it) and the file. */
    public static function fingerprint(SignableDocument $document): string
    {
        return hash('sha256', json_encode([$document->title, Manifest::textSha256($document->text), $document->fileSha256], JSON_THROW_ON_ERROR));
    }

    /**
     * @return array{kind: string, reference: string, fingerprint: string}|null
     */
    private static function shown(mixed $shown): ?array
    {
        if (! is_array($shown) || ! is_string($shown['kind'] ?? null) || ! is_string($shown['reference'] ?? null) || ! is_string($shown['fingerprint'] ?? null)) {
            return null;
        }

        return ['kind' => $shown['kind'], 'reference' => $shown['reference'], 'fingerprint' => $shown['fingerprint']];
    }

    private static function key(string $ticket): string
    {
        return 'signatures:tablet-ticket:'.hash('sha256', $ticket);
    }

    /** Good through its last second: a ticket of 600 s still works at 600 and starts over at 601. */
    private static function seconds(): int
    {
        return config()->integer('signatures.tablet_reading_seconds') + 1;
    }
}
