<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Actions\ConfirmWeek;
use App\Modules\Attendance\Actions\DisputeWeek;
use App\Modules\Attendance\Exceptions\WeekRejected;
use App\Modules\Attendance\Models\WeeklyConfirmation;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Signatures\Contracts\SignableSource;
use App\Modules\Signatures\Data\SignableDocument;
use App\Modules\Signatures\Data\Signer;
use App\Modules\Tenancy\Contracts\Companies;
use Carbon\CarbonImmutable;

/**
 * A person's answer about one of their weeks (criterio 5.2) as a document they sign with their key, without a stroke (spec
 * «Firma por documento» §8): its reference is the week's Monday, its text the week as they read it with their answer
 * (WeekAnswerText), and every answer leaves its acta, the earlier ones kept. Never on the center's tablet, which answers the
 * week as before, with its badge and PIN. Only what ConfirmWeek and DisputeWeek take: a week that changed since it was read, or
 * that the person may not answer that way, is not found; and `signed` answers it through them, so a week that changed in between
 * keeps nothing. Not readonly: why the last answer was refused stays here for the page to say it (`refusal`).
 */
final class WeekSignableSource implements SignableSource
{
    public const string KIND = 'attendance.week';

    private ?string $refusal = null;

    public function __construct(private readonly Roster $roster, private readonly Companies $companies, private readonly PersonTimezone $timezones, private readonly ConfirmWeek $confirm, private readonly DisputeWeek $dispute) {}

    public function kinds(): array
    {
        return [self::KIND];
    }

    public function find(string $kind, string $reference, Signer $signer, array $answer = []): ?SignableDocument
    {
        $read = self::answerOf($answer);
        $person = $signer->employeeId === null ? null : $this->roster->find($signer->employeeId);

        if ($kind !== self::KIND || $read === null || $person?->active !== true || ! $this->companies->current()->allows('attendance')) {
            return null;
        }

        $week = $this->period($person->id, $reference);
        $view = $week === null ? null : PersonWeek::view($person->id, $person->name, $week);

        return $view === null || self::why($week, $view, $read) !== null ? null : new SignableDocument(
            self::KIND,
            $reference,
            $read['answer'] === 'confirm' ? "Confirmación de la semana del {$reference}" : "Objeción de la semana del {$reference}",
            WeekAnswerText::of($view, $read),
            null,
            false,
            false,
            null,
            route('attendance.device.week.show', [$this->companies->current()->slug, $reference]),
            $answer,
        );
    }

    /**
     * Why `$employeeId` may not give `$answer` on the week of `$reference` now, as ConfirmWeek and DisputeWeek say it (`week_not_over`,
     * `week_disputed`, `already_disputed`, `no_marks`, `day_open`, `uncovered_days`, `week_changed`, and `already_confirmed` for a
     * confirmation given before); null when they may, or when it is no week nor answer at all.
     *
     * @param  array<string, scalar>  $answer
     */
    public function refusalOf(string $employeeId, string $reference, array $answer): ?string
    {
        $read = self::answerOf($answer);
        $person = $this->roster->find($employeeId);
        $week = $person === null ? null : $this->period($employeeId, $reference);

        return $read === null || $person === null || $week === null ? null : self::why($week, PersonWeek::view($employeeId, $person->name, $week), $read);
    }

    public function signed(SignableDocument $document, Signer $signer, string $signatureId): bool
    {
        $this->refusal = null;
        $read = self::answerOf($document->answer);

        if ($document->kind !== self::KIND || $signer->employeeId === null || $read === null) {
            return false;
        }

        $monday = CarbonImmutable::parse($document->reference);

        try {
            // A week confirmed meanwhile is given back as it was: then this acta is not its answer, and it is not kept.
            return $read['answer'] === 'confirm'
                ? $this->confirm->handle($signer->employeeId, $monday, null, $read['digest'], signatureId: $signatureId)->signature_id === $signatureId
                : $this->dispute->handle($signer->employeeId, $monday, $read['reason'] ?? '', null, $read['digest'], signatureId: $signatureId)->signature_id === $signatureId;
        } catch (WeekRejected $rejected) {
            $this->refusal = $rejected->reason;

            return false;
        }
    }

    /** Why the last `signed` kept nothing, as ConfirmWeek and DisputeWeek said it; null when they did not refuse it. */
    public function refusal(): ?string
    {
        return $this->refusal;
    }

    /** An answer is given from «Mi semana», never waiting in a list. */
    public function pendingFor(Signer $signer): array
    {
        return [];
    }

    public function pendingCount(): int
    {
        return 0;
    }

    /** The acta carries the reason of a dispute: only who may read the words of the registro (criterio v0.12, M4). */
    public function ability(): string
    {
        return 'manage-attendance';
    }

    /** Someone else's acta of a week, to whoever manages the registro of every center: it is enough that the week was answered. */
    public function mayPrint(string $kind, string $reference, int $userId): bool
    {
        return $kind === self::KIND && self::date($reference) !== null && WeeklyConfirmation::query()->where('week_start', $reference)->exists();
    }

    /**
     * The answer as the page sends it and the acta writes it: confirm with the digest read, or dispute with it and a reason
     * already trimmed, of the length DisputeRequest takes; null for anything else.
     *
     * @param  array<string, scalar>  $answer
     * @return array{answer: 'confirm'|'dispute', reason: string|null, digest: string}|null
     */
    private static function answerOf(array $answer): ?array
    {
        $digest = $answer['digest'] ?? null;
        $reason = $answer['reason'] ?? null;

        if (! is_string($digest) || preg_match('/\A[0-9a-f]{64}\z/', $digest) !== 1) {
            return null;
        }

        return match (true) {
            $answer === ['answer' => 'confirm', 'digest' => $digest] => ['answer' => 'confirm', 'reason' => null, 'digest' => $digest],
            $answer === ['answer' => 'dispute', 'reason' => $reason, 'digest' => $digest] && is_string($reason) && trim($reason) === $reason
                && mb_strlen($reason) >= DisputeWeek::MIN_REASON && mb_strlen($reason) <= DisputeWeek::MAX_REASON => ['answer' => 'dispute', 'reason' => $reason, 'digest' => $digest],
            default => null,
        };
    }

    /**
     * @param  array{status: string, blocked: string|null, digest: string}  $view
     * @param  array{answer: 'confirm'|'dispute', reason: string|null, digest: string}  $read
     */
    private static function why(WeekPeriod $week, array $view, array $read): ?string
    {
        $status = $view['status'];

        return match (true) {
            ! $week->isOver() => 'week_not_over',
            $read['answer'] === 'confirm' && $status === 'confirmed' => 'already_confirmed',
            $read['answer'] === 'confirm' && $status === 'disputed' => 'week_disputed',
            $read['answer'] === 'dispute' && $status === 'disputed' => 'already_disputed',
            $read['answer'] === 'confirm' && $view['blocked'] !== null => $view['blocked'],
            ! hash_equals($view['digest'], $read['digest']) => 'week_changed',
            default => null,
        };
    }

    /** The person's week whose Monday `$reference` is, written as it is (`2026-11-02`); null for any other date. */
    private function period(string $employeeId, string $reference): ?WeekPeriod
    {
        $date = self::date($reference);
        $week = $date === null ? null : WeekPeriod::ofDate($date, $this->timezones->of($employeeId));

        return $week?->start()->toDateString() === $reference ? $week : null;
    }

    private static function date(string $reference): ?CarbonImmutable
    {
        if (preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $reference, $parts) !== 1 || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            return null;
        }

        return CarbonImmutable::parse($reference);
    }
}
